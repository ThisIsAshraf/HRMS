import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";

const MONTHS_SHORT = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
const MONTHS_LONG = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
const DATE_ONLY_REGEX = /^(\d{4})-(\d{2})-(\d{2})$/;

function extractParts(date: Date, timeZone: string): Record<string, string> {
    const parts = new Intl.DateTimeFormat("en-US", {
        timeZone: timeZone || "UTC",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
        hour12: false,
    }).formatToParts(date);

    const map: Record<string, string> = {};
    for (const p of parts) {
        if (p.type !== "literal") map[p.type] = p.value;
    }
    return map;
}

function applyDateTokens(dateFormat: string, yyyy: string, mm: string, dd: string): string {
    const mIdx = Math.max(0, Math.min(11, parseInt(mm, 10) - 1));
    return dateFormat.replace(/Y|m|d|M|F/g, (token) => {
        switch (token) {
            case "Y":
                return yyyy;
            case "m":
                return mm;
            case "d":
                return dd;
            case "M":
                return MONTHS_SHORT[mIdx];
            case "F":
                return MONTHS_LONG[mIdx];
            default:
                return token;
        }
    });
}

function isValidCalendarDate(year: number, month: number, day: number): boolean {
    if (year < 1000 || year > 9999 || month < 1 || month > 12 || day < 1 || day > 31) {
        return false;
    }
    const check = new Date(Date.UTC(year, month - 1, day));
    return (
        check.getUTCFullYear() === year &&
        check.getUTCMonth() === month - 1 &&
        check.getUTCDate() === day
    );
}

export function dateFormatPlaceholder(dateFormat = "Y-m-d"): string {
    switch (dateFormat) {
        case "m/d/Y":
            return "MM/DD/YYYY";
        case "d/m/Y":
            return "DD/MM/YYYY";
        case "d M Y":
            return "DD MMM YYYY";
        case "Y-m-d":
        default:
            return "YYYY-MM-DD";
    }
}

export function parseDateWithConfig(raw: string | null | undefined, dateFormat = "Y-m-d"): string | null {
    const trimmed = String(raw ?? "").trim();
    if (!trimmed) return "";

    // Always accept canonical ISO YYYY-MM-DD
    const isoMatch = DATE_ONLY_REGEX.exec(trimmed);
    if (isoMatch) {
        const y = parseInt(isoMatch[1], 10);
        const m = parseInt(isoMatch[2], 10);
        const d = parseInt(isoMatch[3], 10);
        return isValidCalendarDate(y, m, d) ? trimmed : null;
    }

    // Slash or dash numeric formats: MM/DD/YYYY or DD/MM/YYYY
    const slashMatch = /^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/.exec(trimmed);
    if (slashMatch) {
        const first = parseInt(slashMatch[1], 10);
        const second = parseInt(slashMatch[2], 10);
        const year = parseInt(slashMatch[3], 10);
        const isDayFirst = dateFormat.startsWith("d");
        const month = isDayFirst ? second : first;
        const day = isDayFirst ? first : second;
        if (isValidCalendarDate(year, month, day)) {
            return `${String(year).padStart(4, "0")}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
        }
        return null;
    }

    // DD MMM YYYY or DD Month YYYY (e.g., 10 Feb 2025)
    const namedMatch = /^(\d{1,2})\s+([A-Za-z]+)[,\s]+(\d{4})$/.exec(trimmed);
    if (namedMatch) {
        const day = parseInt(namedMatch[1], 10);
        const monthToken = namedMatch[2].toLowerCase();
        const year = parseInt(namedMatch[3], 10);
        const mIdx = MONTHS_SHORT.findIndex((m) => m.toLowerCase() === monthToken.slice(0, 3));
        if (mIdx >= 0 && isValidCalendarDate(year, mIdx + 1, day)) {
            return `${String(year).padStart(4, "0")}-${String(mIdx + 1).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
        }
        return null;
    }

    return null;
}

export function formatDateWithConfig(
    input: string | Date | null | undefined,
    dateFormat = "Y-m-d",
    timeZone = "UTC",
): string {
    if (!input) return "";

    if (typeof input === "string") {
        const clean = input.trim();
        const dateOnly = DATE_ONLY_REGEX.exec(clean);
        if (dateOnly) {
            return applyDateTokens(dateFormat, dateOnly[1], dateOnly[2], dateOnly[3]);
        }
    }

    const d = input instanceof Date ? input : new Date(input);
    if (Number.isNaN(d.getTime())) return String(input);

    const p = extractParts(d, timeZone);
    return applyDateTokens(dateFormat, p.year || "0000", p.month || "01", p.day || "01");
}

export function formatDateTimeWithConfig(
    input: string | Date | null | undefined,
    dateFormat = "Y-m-d",
    timeFormat = "h:i:s A",
    timeZone = "UTC",
): string {
    if (!input) return "";
    const d = input instanceof Date ? input : new Date(input);
    if (Number.isNaN(d.getTime())) return String(input);

    const dateStr = formatDateWithConfig(d, dateFormat, timeZone);
    const p = extractParts(d, timeZone);
    const hh24 = parseInt(p.hour === "24" ? "0" : p.hour || "0", 10);
    const ampm = hh24 >= 12 ? "PM" : "AM";
    const hh12 = hh24 % 12 === 0 ? 12 : hh24 % 12;

    const timeStr = timeFormat.replace(/H|h|i|s|A|a/g, (token) => {
        switch (token) {
            case "H":
                return String(hh24).padStart(2, "0");
            case "h":
                return String(hh12).padStart(2, "0");
            case "i":
                return p.minute || "00";
            case "s":
                return p.second || "00";
            case "A":
                return ampm;
            case "a":
                return ampm.toLowerCase();
            default:
                return token;
        }
    });

    return `${dateStr} ${timeStr} (${timeZone || "UTC"})`;
}

export function useDateTimeFormat() {
    const page = usePage();

    const getCfg = () => {
        const props = (page.props as Record<string, any>) ?? {};
        const s = (props.siteSettings ?? {}) as Record<string, string>;
        const p = (props.platformSettings ?? {}) as Record<string, string>;
        return {
            dateFormat: s.date_format || p.date_format || "Y-m-d",
            timeFormat: s.time_format || p.time_format || "h:i:s A",
            timeZone: s.default_timezone || p.default_timezone || "UTC",
        };
    };

    const dateFormat = computed(() => getCfg().dateFormat);
    const timeFormat = computed(() => getCfg().timeFormat);
    const timeZone = computed(() => getCfg().timeZone);

    const formatDate = (input: string | Date | null | undefined, tzOverride?: string): string => {
        const cfg = getCfg();
        return formatDateWithConfig(input, cfg.dateFormat, tzOverride || cfg.timeZone);
    };

    const formatDateTime = (input: string | Date | null | undefined, tzOverride?: string): string => {
        const cfg = getCfg();
        return formatDateTimeWithConfig(input, cfg.dateFormat, cfg.timeFormat, tzOverride || cfg.timeZone);
    };

    return { formatDate, formatDateTime, dateFormat, timeFormat, timeZone };
}
