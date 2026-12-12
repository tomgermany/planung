using System;
using System.Collections.Generic;
using System.Linq;

namespace Planung.WebForms.Domain
{
    /// <summary>
    /// Resolves effective-dated contract hours using the same hundredths
    /// representation as the PHP database schema.
    /// </summary>
    public static class ContractHoursResolver
    {
        /// <summary>
        /// Returns the latest entry effective on or before the requested month.
        /// The supplied month is normalized to its first calendar day.
        /// </summary>
        public static ContractHoursEntry Resolve(
            IEnumerable<ContractHoursEntry> history,
            long staffUserId,
            DateTime month)
        {
            if (history == null)
            {
                throw new ArgumentNullException("history");
            }

            DateTime effectiveMonth = new DateTime(month.Year, month.Month, 1);

            return history
                .Where(entry => entry.StaffUserId == staffUserId
                    && entry.EffectiveMonth <= effectiveMonth)
                .OrderByDescending(entry => entry.EffectiveMonth)
                .FirstOrDefault();
        }

        /// <summary>
        /// Calculates weekly or monthly target hours without intermediate
        /// rounding. Weekly hours use the agreed 52/12 conversion.
        /// </summary>
        public static decimal? GetMonthlyTargetHours(ContractHoursEntry entry)
        {
            if (entry == null)
            {
                return null;
            }

            if (entry.WeeklyHundredths.HasValue
                && entry.MonthlyHundredths.HasValue)
            {
                throw new ArgumentException(
                    "A contract entry cannot contain both weekly and monthly hours.",
                    "entry");
            }

            if (entry.WeeklyHundredths.HasValue)
            {
                return (entry.WeeklyHundredths.Value / 100m) * 52m / 12m;
            }

            if (entry.MonthlyHundredths.HasValue)
            {
                return entry.MonthlyHundredths.Value / 100m;
            }

            return null;
        }
    }
}
