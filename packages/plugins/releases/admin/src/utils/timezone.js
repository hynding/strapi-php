/** Every IANA time zone the browser knows, UTC first. */
export const timezones = () => {
  const zones = typeof Intl.supportedValuesOf === 'function' ? Intl.supportedValuesOf('timeZone') : [];

  return ['UTC', ...zones.filter((zone) => zone !== 'UTC')];
};

export const browserTimezone = () => Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';

/** Milliseconds the zone is ahead of UTC at that instant. */
const offsetAt = (instant, timeZone) => {
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat('en-US', {
      timeZone,
      hourCycle: 'h23',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
    })
      .formatToParts(new Date(instant))
      .map(({ type, value }) => [type, value])
  );
  const asUtc = Date.UTC(+parts.year, +parts.month - 1, +parts.day, +parts.hour, +parts.minute, +parts.second);

  return asUtc - Math.floor(instant / 1000) * 1000;
};

/** A wall-clock `YYYY-MM-DDTHH:mm` in `timeZone`, as an ISO instant (UTC). */
export const zonedToIso = (local, timeZone) => {
  const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(local ?? '');
  if (!match) {
    return null;
  }
  const [, year, month, day, hour, minute] = match.map(Number);
  const wall = Date.UTC(year, month - 1, day, hour, minute);
  let instant = wall - offsetAt(wall, timeZone);
  // Near a daylight-saving change the first guess uses the other side's offset.
  instant = wall - offsetAt(instant, timeZone);

  return new Date(instant).toISOString();
};

/** An ISO instant as a wall-clock `YYYY-MM-DDTHH:mm` in `timeZone`, for a datetime input. */
export const isoToZoned = (iso, timeZone) => {
  if (!iso) {
    return '';
  }
  const instant = Date.parse(iso);

  return new Date(instant + offsetAt(instant, timeZone)).toISOString().slice(0, 16);
};

/** An instant as a date and time in the release's time zone, followed by that zone. */
export const formatInZone = (iso, timeZone, locale) => {
  if (!iso) {
    return null;
  }
  const zone = timeZone || 'UTC';
  const formatted = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short', timeZone: zone }).format(new Date(iso));

  return `${formatted} (${zone})`;
};
