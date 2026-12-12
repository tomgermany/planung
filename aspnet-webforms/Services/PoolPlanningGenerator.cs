using System;
using System.Collections.Generic;
using System.Linq;
using Planung.WebForms.Domain;

namespace Planung.WebForms.Services
{
    /// <summary>
    /// Creates the open duty slots for a pool-model planning period.
    /// The caller supplies the team's configured shift templates; this class
    /// does not assume a particular database or hard-code shift times.
    /// </summary>
    public sealed class PoolPlanningGenerator
    {
        /// <summary>
        /// Expands active shift templates into one open pool duty per matching
        /// calendar day. End times at or before the start time belong to the
        /// following day, so overnight shifts are represented correctly.
        /// The period end is exclusive and is interpreted as a date boundary.
        /// </summary>
        public IList<ShiftAssignment> Generate(
            long teamId,
            DateTime periodStart,
            DateTime periodEnd,
            IEnumerable<ShiftTemplate> templates)
        {
            if (periodEnd <= periodStart)
            {
                throw new ArgumentException("The planning period end must be later than its start.");
            }

            var templateList = (templates ?? Enumerable.Empty<ShiftTemplate>())
                .Where(template => template != null)
                .ToList();

            var generated = new List<ShiftAssignment>();
            DateTime firstDay = periodStart.Date;
            DateTime lastDayExclusive = periodEnd.Date;

            // If a non-midnight end is supplied, include that calendar day.
            if (periodEnd.TimeOfDay != TimeSpan.Zero)
            {
                lastDayExclusive = lastDayExclusive.AddDays(1);
            }

            for (DateTime day = firstDay; day < lastDayExclusive; day = day.AddDays(1))
            {
                foreach (ShiftTemplate template in templateList)
                {
                    if (template.ActiveDays == null
                        || !template.ActiveDays.Contains(day.DayOfWeek))
                    {
                        continue;
                    }

                    if (template.StartTime < TimeSpan.Zero
                        || template.StartTime >= TimeSpan.FromDays(1)
                        || template.EndTime < TimeSpan.Zero
                        || template.EndTime >= TimeSpan.FromDays(1))
                    {
                        throw new ArgumentException("Shift template times must be within one calendar day.");
                    }

                    DateTime start = day.Add(template.StartTime);
                    DateTime end = day.Add(template.EndTime);

                    // Equal start/end means a 24-hour duty; earlier end means
                    // a duty that crosses midnight into the following day.
                    if (end <= start)
                    {
                        end = end.AddDays(1);
                    }

                    generated.Add(new ShiftAssignment
                    {
                        TeamId = teamId,
                        StaffUserId = null,
                        EmployeeLabel = "Offener Pooldienst",
                        TypeCode = template.TypeCode,
                        Start = start,
                        End = end
                    });
                }
            }

            return generated;
        }
    }
}
