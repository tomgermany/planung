using System;
using System.Collections.Generic;
using System.Linq;
using Planung.WebForms.Domain;

namespace Planung.WebForms.Services
{
    /// <summary>
    /// Performs model-independent checks on a generated proposal.
    ///
    /// The service deliberately accumulates domain conflicts instead of
    /// throwing or aborting when a schedule is imperfect. This preserves a
    /// useful best-effort preview for the team lead to review.
    /// </summary>
    public sealed class PlanningPreviewService
    {
        public PlanningPreview Evaluate(
            PlanningModel model,
            DateTime periodStart,
            DateTime periodEnd,
            IEnumerable<ShiftAssignment> proposedShifts,
            IEnumerable<StaffAbsence> absences,
            IEnumerable<StaffMember> teamMembers,
            IEnumerable<ShiftAssignment> existingShifts = null)
        {
            if (periodEnd <= periodStart)
            {
                throw new ArgumentException("The planning period end must be later than its start.");
            }

            var preview = new PlanningPreview
            {
                Model = model,
                PeriodStart = periodStart,
                PeriodEnd = periodEnd
            };

            var shifts = (proposedShifts ?? Enumerable.Empty<ShiftAssignment>()).ToList();
            var absenceList = (absences ?? Enumerable.Empty<StaffAbsence>()).ToList();
            var existingShiftList = (existingShifts ?? Enumerable.Empty<ShiftAssignment>())
                .Where(item => item.IsValidInterval)
                .ToList();

            // Null means the caller did not load membership data. An empty
            // list is a real snapshot of a team without active members.
            IList<long> memberList = teamMembers == null
                ? null
                : teamMembers.Where(member => member.IsActive)
                    .Select(member => member.UserId)
                    .ToList();
            preview.Shifts = shifts;

            AddInvalidIntervalConflicts(preview, shifts);
            AddUnassignedPoolShiftConflicts(preview, shifts, model);
            AddExistingRosterConflicts(preview, shifts, existingShiftList);
            AddMissingStaffConflicts(preview, shifts, memberList);
            AddDoubleBookingConflicts(preview, shifts);
            AddAbsenceConflicts(preview, shifts, absenceList);
            AddCoverageGapConflicts(preview, periodStart, periodEnd, shifts);

            return preview;
        }

        private static void AddInvalidIntervalConflicts(
            PlanningPreview preview,
            IEnumerable<ShiftAssignment> shifts)
        {
            foreach (ShiftAssignment shift in shifts.Where(item => !item.IsValidInterval))
            {
                preview.Conflicts.Add(new PlanningConflict
                {
                    Type = PlanningConflictType.InvalidShiftInterval,
                    Start = shift.Start,
                    End = shift.End,
                    StaffUserId = shift.StaffUserId,
                    Message = "Das Dienstende liegt nicht nach dem Dienstbeginn."
                });
            }
        }

        private static void AddUnassignedPoolShiftConflicts(
            PlanningPreview preview,
            IEnumerable<ShiftAssignment> shifts,
            PlanningModel model)
        {
            if (model != PlanningModel.Pool)
            {
                return;
            }

            foreach (ShiftAssignment shift in shifts.Where(item =>
                item.IsValidInterval && !item.StaffUserId.HasValue))
            {
                preview.Conflicts.Add(new PlanningConflict
                {
                    Type = PlanningConflictType.UnassignedPoolShift,
                    Start = shift.Start,
                    End = shift.End,
                    Message = "Der Pooldienst ist noch keiner Person zugeordnet."
                });
            }
        }

        private static void AddExistingRosterConflicts(
            PlanningPreview preview,
            IEnumerable<ShiftAssignment> proposedShifts,
            IEnumerable<ShiftAssignment> existingShifts)
        {
            foreach (ShiftAssignment proposed in proposedShifts.Where(item => item.IsValidInterval))
            {
                foreach (ShiftAssignment existing in existingShifts.Where(item =>
                    item.TeamId == proposed.TeamId
                    && item.Start < proposed.End
                    && item.End > proposed.Start))
                {
                    DateTime collisionStart = proposed.Start > existing.Start
                        ? proposed.Start : existing.Start;
                    DateTime collisionEnd = proposed.End < existing.End
                        ? proposed.End : existing.End;

                    preview.Conflicts.Add(new PlanningConflict
                    {
                        Type = PlanningConflictType.ExistingRosterCollision,
                        Start = collisionStart,
                        End = collisionEnd,
                        StaffUserId = proposed.StaffUserId,
                        Message = "Der Vorschlag überschneidet sich mit einem bereits gespeicherten Dienst. Eine Übernahme darf diesen Dienst nicht stillschweigend überschreiben."
                    });
                }
            }
        }

        private static void AddMissingStaffConflicts(
            PlanningPreview preview,
            IEnumerable<ShiftAssignment> shifts,
            IList<long> activeTeamMemberIds)
        {
            // A null list means membership data was not supplied. An empty
            // list is valid input and means every assigned person is unknown.
            if (activeTeamMemberIds == null)
            {
                return;
            }

            foreach (ShiftAssignment shift in shifts.Where(item =>
                item.StaffUserId.HasValue
                && !activeTeamMemberIds.Contains(item.StaffUserId.Value)))
            {
                preview.Conflicts.Add(new PlanningConflict
                {
                    Type = PlanningConflictType.MissingStaffMember,
                    Start = shift.Start,
                    End = shift.End,
                    StaffUserId = shift.StaffUserId,
                    Message = "Die zugeordnete Person ist kein aktives Mitglied dieses Teams."
                });
            }
        }

        private static void AddDoubleBookingConflicts(
            PlanningPreview preview,
            IEnumerable<ShiftAssignment> shifts)
        {
            var validAssigned = shifts
                .Where(shift => shift.IsValidInterval && shift.StaffUserId.HasValue)
                .GroupBy(shift => shift.StaffUserId.Value);

            foreach (var staffShifts in validAssigned)
            {
                ShiftAssignment[] ordered = staffShifts.OrderBy(shift => shift.Start).ToArray();

                for (int i = 0; i < ordered.Length; i++)
                {
                    for (int j = i + 1; j < ordered.Length; j++)
                    {
                        if (ordered[j].Start >= ordered[i].End)
                        {
                            break;
                        }

                        DateTime overlapStart = ordered[i].Start > ordered[j].Start
                            ? ordered[i].Start : ordered[j].Start;
                        DateTime overlapEnd = ordered[i].End < ordered[j].End
                            ? ordered[i].End : ordered[j].End;

                        preview.Conflicts.Add(new PlanningConflict
                        {
                            Type = PlanningConflictType.DoubleBooking,
                            Start = overlapStart,
                            End = overlapEnd,
                            StaffUserId = staffShifts.Key,
                            Message = "Die Person ist in diesem Zeitraum mehreren Diensten zugeordnet."
                        });
                    }
                }
            }
        }

        private static void AddAbsenceConflicts(
            PlanningPreview preview,
            IEnumerable<ShiftAssignment> shifts,
            IEnumerable<StaffAbsence> absences)
        {
            foreach (ShiftAssignment shift in shifts.Where(item =>
                item.IsValidInterval && item.StaffUserId.HasValue))
            {
                foreach (StaffAbsence absence in absences.Where(item =>
                    item.StaffUserId == shift.StaffUserId
                    && item.End > item.Start
                    && item.Start < shift.End
                    && item.End > shift.Start))
                {
                    DateTime collisionStart = shift.Start > absence.Start
                        ? shift.Start : absence.Start;
                    DateTime collisionEnd = shift.End < absence.End
                        ? shift.End : absence.End;

                    preview.Conflicts.Add(new PlanningConflict
                    {
                        Type = PlanningConflictType.AbsenceCollision,
                        Start = collisionStart,
                        End = collisionEnd,
                        StaffUserId = shift.StaffUserId,
                        Message = absence.IsProvisional
                            ? "Dienst kollidiert mit einer vorläufigen Abwesenheit."
                            : "Dienst kollidiert mit einer festen Abwesenheit."
                    });
                }
            }
        }

        private static void AddCoverageGapConflicts(
            PlanningPreview preview,
            DateTime periodStart,
            DateTime periodEnd,
            IEnumerable<ShiftAssignment> shifts)
        {
            // Sweep across all interval boundaries. This checks coverage
            // without iterating minute by minute and correctly handles
            // overnight duties and month/year boundaries.
            var boundaries = new SortedSet<DateTime>
            {
                periodStart,
                periodEnd
            };

            foreach (ShiftAssignment shift in shifts.Where(item => item.IsValidInterval))
            {
                DateTime clippedStart = shift.Start < periodStart ? periodStart : shift.Start;
                DateTime clippedEnd = shift.End > periodEnd ? periodEnd : shift.End;

                if (clippedStart < clippedEnd)
                {
                    boundaries.Add(clippedStart);
                    boundaries.Add(clippedEnd);
                }
            }

            DateTime[] points = boundaries.ToArray();
            DateTime? gapStart = null;

            for (int i = 0; i < points.Length - 1; i++)
            {
                DateTime segmentStart = points[i];
                DateTime segmentEnd = points[i + 1];

                bool coveredByDutySlot = shifts.Any(shift =>
                    shift.IsValidInterval
                    && (shift.StaffUserId.HasValue || preview.Model == PlanningModel.Pool)
                    && shift.Start <= segmentStart
                    && shift.End >= segmentEnd);

                if (!coveredByDutySlot && !gapStart.HasValue)
                {
                    gapStart = segmentStart;
                }
                else if (coveredByDutySlot && gapStart.HasValue)
                {
                    AddCoverageGap(preview, gapStart.Value, segmentStart);
                    gapStart = null;
                }
            }

            if (gapStart.HasValue)
            {
                AddCoverageGap(preview, gapStart.Value, periodEnd);
            }
        }

        private static void AddCoverageGap(
            PlanningPreview preview,
            DateTime start,
            DateTime end)
        {
            if (end <= start)
            {
                return;
            }

            preview.Conflicts.Add(new PlanningConflict
            {
                Type = PlanningConflictType.CoverageGap,
                Start = start,
                End = end,
                Message = "In diesem Zeitraum ist keine Person für die Mindestbesetzung zugeordnet."
            });
        }
    }
}
