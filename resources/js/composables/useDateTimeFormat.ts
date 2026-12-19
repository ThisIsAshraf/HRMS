import { usePage } from "@inertiajs/vue3";

const MONTHS_SHORT = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
const MONTHS_LONG = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];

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

export function formatDateWithConfig(
    input: string | Date | null | undefined,
    dateFormat = "Y-m-d",
    timeZone = "UTC",
): string {
    if (!input) return "";
    const d = input instanceof Date ? input : new Date(input);
    if (Number.isNaN(d.getTime())) return String(input);

    const p = extractParts(d, timeZone);
    const yyyy = p.year || "0000";
    const mm = p.month || "01";
    const dd = p.day || "01";
    const mIdx = Math.max(0, Math.min(11, parseInt(mm, 10) - 1));

    return dateFormat
        .replace(/Y/g, yyyy)
        .replace(/m/g, mm)
        .replace(/d/g, dd)
        .replace(/M/g, MONTHS_SHORT[mIdx])
        .replace(/F/g, MONTHS_LONG[mIdx]);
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

    const timeStr = timeFormat
        .replace(/H/g, String(hh24).padStart(2, "0"))
        .replace(/h/g, String(hh12).padStart(2, "0"))
        .replace(/i/g, p.minute || "00")
        .replace(/s/g, p.second || "00")
        .replace(/A/g, ampm)
        .replace(/a/g, ampm.toLowerCase());

    return `${dateStr} ${timeStr} (${timeZone || "UTC"})`;
}

export function useDateTimeFormat() {
    const page = usePage();
    const getCfg = () => {
        const s = ((page.props as Record<string, any>)?.siteSettings ?? {}) as Record<string, string>;
        return {
            dateFormat: s.date_format || "Y-m-d",
            timeFormat: s.time_format || "h:i:s A",
            timeZone: s.default_timezone || "UTC",
        };
    };

    const formatDate = (input: string | Date | null | undefined, tzOverride?: string): string => {
        const cfg = getCfg();
        return formatDateWithConfig(input, cfg.dateFormat, tzOverride || cfg.timeZone);
    };

    const formatDateTime = (input: string | Date | null | undefined, tzOverride?: string): string => {
        const cfg = getCfg();
        return formatDateTimeWithConfig(input, cfg.dateFormat, cfg.timeFormat, tzOverride || cfg.timeZone);
    };

    return { formatDate, formatDateTime };
}
