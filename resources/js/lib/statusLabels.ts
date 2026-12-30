/**
 * Plain-language display labels for stored status and type values.
 * Keys are normalized to lowercase words separated by spaces.
 */
const statusLabels: Record<string, string> = {
    checked_out: 'In use',
    unserviceable: 'Unusable',
    serviceable: 'Usable',
    condemned: 'For disposal',
    partially_issued: 'Partially released',
    issued: 'Released',
    backordered: 'Waiting for stock',
    partial: 'Partially received',
    consumable: 'Supply',
    recount_requested: 'Recount needed',
    acquisition: 'Added',
    condition_change: 'Condition change',
    corrective: 'Corrective repair',
    preventive: 'Preventive maintenance',
};

const normalizedLabels: Record<string, string> = Object.fromEntries(
    Object.entries(statusLabels).map(([key, label]) => [
        key.replace(/_/g, ' '),
        label,
    ]),
);

/**
 * Convert a raw value such as `in_progress`, `Checked_Out`, or
 * `PartiallyIssued` into a sentence-case label for display.
 */
export function statusLabel(value: string | null | undefined): string {
    if (!value) {
        return '';
    }

    const words = value
        .replace(/([a-z])([A-Z])/g, '$1 $2')
        .replace(/[_-]+/g, ' ')
        .trim()
        .toLowerCase();

    return (
        normalizedLabels[words] ??
        words.charAt(0).toUpperCase() + words.slice(1)
    );
}
