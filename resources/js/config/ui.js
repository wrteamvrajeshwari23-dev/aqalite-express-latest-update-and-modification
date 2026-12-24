// Panel-wide UI settings. Change a value here and every screen follows.

/**
 * Dropdowns (<AppSelect>) show a search box only when the list has MORE items than this.
 * Shorter lists open as a plain list. A dropdown can still force it with :searchable="true|false".
 */
export const DROPDOWN_SEARCH_MIN_ITEMS = 10;

/**
 * Fixed ranges offered by every date range picker (<AppDateRange>), in this order, above "Custom range".
 * Each range ends today. `amount` + `unit` (moment units: 'days', 'months', 'years') go back from today;
 * { amount: 0, unit: 'days' } is today only. Add, remove or reorder entries here to change every picker.
 * `label` is a translation key, `fallback` the English text used when the key is missing.
 */
export const DATE_RANGE_PRESETS = [
    { key: 'today', label: 'today', fallback: 'Today', amount: 0, unit: 'days' },
    { key: '7d', label: 'last_7_days', fallback: 'Last 7 days', amount: 7, unit: 'days' },
    { key: '1m', label: 'last_1_month', fallback: 'Last 1 month', amount: 1, unit: 'months' },
    { key: '12m', label: 'last_12_months', fallback: 'Last 12 months', amount: 12, unit: 'months' },
];

/** First day of the week in every calendar: 0 = Sunday, 1 = Monday. */
export const CALENDAR_WEEK_START = 1;
