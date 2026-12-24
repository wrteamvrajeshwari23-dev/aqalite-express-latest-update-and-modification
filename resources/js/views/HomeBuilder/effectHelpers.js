// Which effect an area shows right now. Same rule as app/Support/HomeBuilder/HomeEffect.php:
// the first live calendar entry, else the default effect.
import { reactive } from 'vue';
import { parseUtc } from './scheduleHelpers.js';

// Calendar entry the admin asked to see in the preview, whatever its dates (not saved).
export const effectPreview = reactive({ entry: null });

const dayOfYear = (d) => d.toISOString().slice(5, 19);

export function entryState(entry, now = new Date()) {
    const from = parseUtc(entry.starts_at);
    const until = parseUtc(entry.ends_at);
    if (!from || !until) return 'incomplete';
    if (until <= from) return 'invalid';
    if (now < from) return 'upcoming';
    if (!entry.yearly) return now < until ? 'live' : 'ended';
    const nextYear = new Date(from);
    nextYear.setUTCFullYear(nextYear.getUTCFullYear() + 1);
    if (until >= nextYear) return 'live';
    const start = dayOfYear(from), end = dayOfYear(until), today = dayOfYear(now);
    const inside = start <= end ? (today >= start && today < end) : (today >= start || today < end);
    return inside ? 'live' : 'upcoming';
}

export function pickEffect(cfg) {
    const list = (cfg && cfg.effect_calendar) || [];
    return list.find(e => e === effectPreview.entry) || list.find(e => entryState(e) === 'live') || cfg || {};
}
