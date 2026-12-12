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
                    && new DateTime(entry.EffectiveMonth.Year, entry.EffectiveMonth.Month, 1) <= effectiveMonth)
                .OrderByDescending(entry => entry.EffectiveMonth.Year)
                .ThenByDescending(entry => entry.EffectiveMonth.Month)
                .FirstOrDefault();
        }

        /// <summary>
        /// Returns the stored weekly contract value as an exact decimal.
        /// Hundredths are converted directly, so 40.00, 32.00 and 20.00
        /// remain exact values and are never represented as binary floats.
        /// </summary>
        public static decimal? GetWeeklyHours(ContractHoursEntry entry)
        {
            if (entry == null || !entry.WeeklyHundredths.HasValue)
            {
                return null;
            }

            return entry.WeeklyHundredths.Value / 100m;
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
