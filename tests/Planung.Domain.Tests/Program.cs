using System;
using System.Collections.Generic;
using System.Linq;
using Planung.WebForms.Domain;
using Planung.WebForms.Services;

namespace Planung.Domain.Tests
{
    /// <summary>
    /// Small dependency-free regression runner for the shared .NET domain
    /// services. A failing assertion returns a non-zero process exit code so
    /// the suite can run on a Windows GitHub Actions runner.
    /// </summary>
    internal static class Program
    {
        private static int Main()
        {
            try
            {
                TestContractHoursResolution();
                TestOvernightShiftAndCoverage();
                TestCoverageGapIsReportedWithoutAborting();
                TestAbsenceAndDoubleBookingAreReported();
                TestUnknownTeamMemberIsReported();
                TestContractHourPercentages();
                TestExistingRosterCollisionIsReported();
                TestPoolGeneratorCreatesOvernightOpenDuties();
                Console.WriteLine("All ASP.NET domain tests passed.");
                return 0;
            }
            catch (Exception exception)
            {
                Console.Error.WriteLine(exception);
                return 1;
            }
        }

        private static void TestContractHoursResolution()
        {
            var history = new List<ContractHoursEntry>
            {
                new ContractHoursEntry
                {
                    StaffUserId = 7,
                    EffectiveMonth = new DateTime(2026, 1, 1),
                    WeeklyHundredths = 4000
                },
                new ContractHoursEntry
                {
                    StaffUserId = 7,
                    EffectiveMonth = new DateTime(2026, 7, 1),
                    WeeklyHundredths = 2000
                }
            };

            ContractHoursEntry entry = ContractHoursResolver.Resolve(
                history, 7, new DateTime(2026, 8, 15));

            Assert(entry != null && entry.WeeklyHundredths == 2000,
                "The latest effective contract entry must be selected.");
            Assert(Math.Round(ContractHoursResolver.GetMonthlyTargetHours(entry).Value, 8) == 86.66666667m,
                "20 weekly hours must be converted using 52/12 without premature rounding.");
        }

        private static void TestOvernightShiftAndCoverage()
        {
            DateTime start = new DateTime(2027, 1, 1, 22, 0, 0);
            DateTime end = new DateTime(2027, 1, 2, 6, 0, 0);
            var service = new PlanningPreviewService();

            PlanningPreview preview = service.Evaluate(
                PlanningModel.RotationA,
                start,
                end,
                new[]
                {
                    new ShiftAssignment
                    {
                        TeamId = 1,
                        StaffUserId = 11,
                        Start = start,
                        End = end,
                        TypeCode = "ND"
                    }
                },
                new StaffAbsence[0],
                new[]
                {
                    new StaffMember { UserId = 11, DisplayName = "Testperson", IsActive = true }
                });

            Assert(preview.Conflicts.Count == 0,
                "An overnight shift must cover its complete interval without a false gap.");
        }

        private static void TestCoverageGapIsReportedWithoutAborting()
        {
            DateTime start = new DateTime(2027, 1, 1, 0, 0, 0);
            DateTime end = start.AddHours(24);
            var service = new PlanningPreviewService();

            PlanningPreview preview = service.Evaluate(
                PlanningModel.Pool,
                start,
                end,
                new[]
                {
                    new ShiftAssignment
                    {
                        TeamId = 1,
                        StaffUserId = 11,
                        Start = start,
                        End = start.AddHours(8),
                        TypeCode = "FD"
                    }
                },
                new StaffAbsence[0],
                new[]
                {
                    new StaffMember { UserId = 11, DisplayName = "Testperson", IsActive = true }
                });

            Assert(preview.Shifts.Count == 1,
                "The generated proposal must be retained when it contains a conflict.");
            Assert(preview.Conflicts.Any(item => item.Type == PlanningConflictType.CoverageGap),
                "Uncovered periods must be visible as coverage conflicts.");
        }

        private static void TestAbsenceAndDoubleBookingAreReported()
        {
            DateTime start = new DateTime(2027, 1, 1, 6, 0, 0);
            var service = new PlanningPreviewService();

            PlanningPreview preview = service.Evaluate(
                PlanningModel.Block,
                start,
                start.AddHours(16),
                new[]
                {
                    new ShiftAssignment
                    {
                        TeamId = 1,
                        StaffUserId = 22,
                        Start = start,
                        End = start.AddHours(8),
                        TypeCode = "FD"
                    },
                    new ShiftAssignment
                    {
                        TeamId = 1,
                        StaffUserId = 22,
                        Start = start.AddHours(4),
                        End = start.AddHours(12),
                        TypeCode = "SD"
                    }
                },
                new[]
                {
                    new StaffAbsence
                    {
                        StaffUserId = 22,
                        Start = start.AddHours(2),
                        End = start.AddHours(3),
                        IsProvisional = false
                    }
                },
                new[]
                {
                    new StaffMember { UserId = 22, DisplayName = "Testperson", IsActive = true }
                });

            Assert(preview.Conflicts.Any(item => item.Type == PlanningConflictType.DoubleBooking),
                "Overlapping assignments for one person must be reported.");
            Assert(preview.Conflicts.Any(item => item.Type == PlanningConflictType.AbsenceCollision),
                "Assignments overlapping an absence must be reported.");
        }


        private static void TestUnknownTeamMemberIsReported()
        {
            DateTime start = new DateTime(2027, 1, 1, 6, 0, 0);
            var service = new PlanningPreviewService();

            PlanningPreview preview = service.Evaluate(
                PlanningModel.RotationB,
                start,
                start.AddHours(8),
                new[]
                {
                    new ShiftAssignment
                    {
                        TeamId = 1,
                        StaffUserId = 99,
                        Start = start,
                        End = start.AddHours(8),
                        TypeCode = "FD"
                    }
                },
                new StaffAbsence[0],
                new StaffMember[0]);

            Assert(preview.Conflicts.Any(item =>
                item.Type == PlanningConflictType.MissingStaffMember),
                "A person outside the active team membership must be reported.");
        }

        private static void TestContractHourPercentages()
        {
            var fortyHours = new ContractHoursEntry { WeeklyHundredths = 4000 };
            var thirtyTwoHours = new ContractHoursEntry { WeeklyHundredths = 3200 };
            var twentyHours = new ContractHoursEntry { WeeklyHundredths = 2000 };

            Assert(ContractHoursResolver.GetWeeklyHours(fortyHours).Value == 40.00m,
                "40 weekly hours must remain exactly 40.00.");
            Assert(ContractHoursResolver.GetWeeklyHours(thirtyTwoHours).Value == 32.00m,
                "32 weekly hours must remain exactly 32.00.");
            Assert(ContractHoursResolver.GetWeeklyHours(twentyHours).Value == 20.00m,
                "20 weekly hours must remain exactly 20.00.");
            Assert(Math.Round(ContractHoursResolver.GetMonthlyTargetHours(fortyHours).Value, 2) == 173.33m,
                "40 weekly hours must be preserved as 40.00 weekly hours.");
            Assert(Math.Round(ContractHoursResolver.GetMonthlyTargetHours(thirtyTwoHours).Value, 2) == 138.67m,
                "32 weekly hours must be preserved as 32.00 weekly hours.");
            Assert(Math.Round(ContractHoursResolver.GetMonthlyTargetHours(twentyHours).Value, 2) == 86.67m,
                "20 weekly hours must be preserved as 20.00 weekly hours.");
        }


        private static void TestExistingRosterCollisionIsReported()
        {
            DateTime start = new DateTime(2027, 1, 1, 6, 0, 0);
            var service = new PlanningPreviewService();

            PlanningPreview preview = service.Evaluate(
                PlanningModel.Block,
                start,
                start.AddHours(8),
                new[]
                {
                    new ShiftAssignment
                    {
                        TeamId = 3,
                        StaffUserId = 31,
                        Start = start,
                        End = start.AddHours(8),
                        TypeCode = "FD"
                    }
                },
                new StaffAbsence[0],
                new[]
                {
                    new StaffMember { UserId = 31, DisplayName = "Testperson", IsActive = true }
                },
                new[]
                {
                    new ShiftAssignment
                    {
                        TeamId = 3,
                        StaffUserId = 32,
                        Start = start,
                        End = start.AddHours(8),
                        TypeCode = "FD"
                    }
                });

            Assert(preview.Conflicts.Any(item =>
                item.Type == PlanningConflictType.ExistingRosterCollision),
                "A proposal must explicitly report overlap with a stored shift.");
        }


        private static void TestPoolGeneratorCreatesOvernightOpenDuties()
        {
            DateTime start = new DateTime(2027, 1, 1);
            DateTime end = start.AddDays(1);
            var allDays = new[]
            {
                DayOfWeek.Monday, DayOfWeek.Tuesday, DayOfWeek.Wednesday,
                DayOfWeek.Thursday, DayOfWeek.Friday, DayOfWeek.Saturday,
                DayOfWeek.Sunday
            };
            var templates = new[]
            {
                new ShiftTemplate
                {
                    TypeCode = "FD", TypeName = "Frühdienst",
                    StartTime = new TimeSpan(6, 0, 0),
                    EndTime = new TimeSpan(14, 0, 0),
                    ActiveDays = allDays
                },
                new ShiftTemplate
                {
                    TypeCode = "SD", TypeName = "Spätdienst",
                    StartTime = new TimeSpan(14, 0, 0),
                    EndTime = new TimeSpan(22, 0, 0),
                    ActiveDays = allDays
                },
                new ShiftTemplate
                {
                    TypeCode = "ND", TypeName = "Nachtdienst",
                    StartTime = new TimeSpan(22, 0, 0),
                    EndTime = new TimeSpan(6, 0, 0),
                    ActiveDays = allDays
                }
            };

            var generator = new PoolPlanningGenerator();
            IList<ShiftAssignment> shifts = generator.Generate(5, start, end, templates);

            Assert(shifts.Count == 4,
                "The pool generator must include the preceding overnight tail and the three duties starting on day one.");
            ShiftAssignment night = shifts.Single(item =>
                item.TypeCode == "ND" && item.Start.Date == start.Date);
            ShiftAssignment precedingNight = shifts.Single(item =>
                item.TypeCode == "ND" && item.Start.Date == start.AddDays(-1).Date);
            Assert(night.End == start.AddDays(1).AddHours(6),
                "An overnight pool duty must end on the following calendar day.");
            Assert(precedingNight.End == start.AddHours(6),
                "The previous day's night duty must cover the first six hours of the planning period.");
            Assert(shifts.All(item => !item.StaffUserId.HasValue),
                "Pool duties must initially remain unassigned.");

            var previewService = new PlanningPreviewService();
            PlanningPreview preview = previewService.Evaluate(
                PlanningModel.Pool,
                start,
                end,
                shifts,
                new StaffAbsence[0],
                new StaffMember[0]);

            Assert(!preview.Conflicts.Any(item => item.Type == PlanningConflictType.CoverageGap),
                "Configured open pool slots cover the service intervals in the planning preview.");
            Assert(preview.Conflicts.Count(item =>
                item.Type == PlanningConflictType.UnassignedPoolShift) == 4,
                "Every unassigned pool duty must be visible as an open duty.");
        }

        private static void Assert(bool condition, string message)
        {
            if (!condition)
            {
                throw new InvalidOperationException(message);
            }
        }
    }
}
