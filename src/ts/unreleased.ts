/**
 * In place of BGA's translation marker on the texts of an unreleased expansion: BGA scans the code for
 * its markers, and translators would see them. On release, put the real marker back.
 */
export function unreleased(text: string): string {
    return text;
}
