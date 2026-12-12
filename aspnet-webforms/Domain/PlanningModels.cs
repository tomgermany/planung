using System;
using System.Collections.Generic;

namespace Planung.WebForms.Domain
{
    /// <summary>
    /// Identifies the four planning approaches supported by the PHP reference
    /// application. The value is descriptive; each generator is implemented
    /// separately and must produce the same domain preview contract.
    /// </summary>
    public enum PlanningModel
    {
        RotationA,
        RotationB,
        Block,
        Pool
    }

    /// <summary>
    /// Describes one person who may be assigned to shifts in a team.
    /// Contract hours are stored as hundredths to avoid floating-point drift.
    /// </summary>
    public sealed class StaffMember
    {
        public long UserId { get; set; }
        public string DisplayName { get; set; }
        public bool IsActive { get; set; }
    }

    /// <summary>
    /// Team-configured template used to create pool duties.
    /// ActiveDays determines on which weekdays the template is generated.
    /// </summary>
    public sealed class ShiftTemplate
    {
        public string TypeCode { get; set; }
        public string TypeName { get; set; }
        public TimeSpan StartTime { get; set; }
        public TimeSpan EndTime { get; set; }
        public IList<DayOfWeek> ActiveDays { get; set; }
    }

    /// <summary>
    /// A concrete duty interval. End must be later than Start; overnight
    /// duties are represented by an End value on the following calendar day.
    /// A null StaffUserId represents an unassigned/open pool duty.
    /// </summary>
    public sealed class ShiftAssignment
    {
        public long? ShiftId { get; set; }
        public long TeamId { get; set; }
        public long? StaffUserId { get; set; }
        public string EmployeeLabel { get; set; }
        public string TypeCode { get; set; }
        public string TypeName { get; set; }
        public bool IsPoolOpen { get; set; }
        public DateTime Start { get; set; }
        public DateTime End { get; set; }

        public bool IsValidInterval
        {
            get { return End > Start; }
        }
    }

    /// <summary>
    /// A fixed absence interval for one team member.
    /// </summary>
    public sealed class StaffAbsence
    {
        public long StaffUserId { get; set; }
        public DateTime Start { get; set; }
        public DateTime End { get; set; }
        public bool IsProvisional { get; set; }
        public string Category { get; set; }
    }

    /// <summary>
    /// Historical contract-hours record. Exactly one of weekly or monthly
    /// hundredths is expected to be populated, matching the PHP schema.
    /// </summary>
    public sealed class ContractHoursEntry
    {
        public long StaffUserId { get; set; }
        public DateTime EffectiveMonth { get; set; }
        public int? WeeklyHundredths { get; set; }
        public int? MonthlyHundredths { get; set; }
    }

    public enum PlanningConflictType
    {
        InvalidShiftInterval,
        MissingStaffMember,
        DoubleBooking,
        AbsenceCollision,
        CoverageGap,
        ExistingRosterCollision,
        UnassignedPoolShift
    }

    /// <summary>
    /// A reviewable planning issue. Conflicts are data, not exceptions:
    /// one conflict must never discard the rest of a generated proposal.
    /// </summary>
    public sealed class PlanningConflict
    {
        public PlanningConflictType Type { get; set; }
        public DateTime Start { get; set; }
        public DateTime End { get; set; }
        public long? StaffUserId { get; set; }
        public string Message { get; set; }
    }

    /// <summary>
    /// The common output shape for all planning model previews.
    /// The preview is never implicitly adopted into the live roster.
    /// </summary>
    public sealed class PlanningPreview
    {
        public PlanningModel Model { get; set; }
        public DateTime PeriodStart { get; set; }
        public DateTime PeriodEnd { get; set; }
        public IList<ShiftAssignment> Shifts { get; set; }
        public IList<PlanningConflict> Conflicts { get; set; }

        public PlanningPreview()
        {
            Shifts = new List<ShiftAssignment>();
            Conflicts = new List<PlanningConflict>();
        }
    }
}
