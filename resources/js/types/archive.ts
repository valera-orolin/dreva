export type ConfessionPeriod = {
    confession: string;
    from_year: number | string | null;
};
export type ArchiveOptions = {
    confessions: string[];
    settlementTypes: { value: string; label: string }[];
};
export type Parish = {
    surnames_count?: number;
    books_count?: number;
    settlements_count?: number;
    id: number;
    name_be: string;
    alternative_names: { name: string; language?: string | null }[] | null;
    confessions?: ConfessionPeriod[] | null;
    note: string | null;
};
export type Settlement = {
    id: number;
    parish_id: number;
    name_be: string;
    alternative_names: { name: string; language?: string | null }[] | null;
    settlement_type: string | null;
    note: string | null;
    parish?: Parish;
    materials_count?: number;
};
export function settlementTypeLabel(type?: string | null): string {
    return type
        ? type.charAt(0).toLocaleUpperCase() + type.slice(1)
        : 'Тып не пазначаны';
}
export type Book = {
    id: number;
    parish_id: number;
    year: number;
    parish?: Parish;
    records_count?: number;
    total_records_count?: number;
};
export type RevisionMaterial = {
    id: number;
    settlement_id: number;
    year: number | null;
    settlement?: Settlement;
    records_count?: number;
};
export type RecordKind =
    | 'BirthBaptism'
    | 'Marriage'
    | 'DeathBurial'
    | 'RevisionHousehold';
export type PartialDate = {
    event: string;
    year: number | null;
    month: number | null;
    day: number | null;
};
export type ArchiveRecord = {
    id: number;
    metric_book_id: number | null;
    revision_material_id: number | null;
    record_kind: RecordKind;
    household_number: string | null;
    historical_number: string | null;
    texts: { transcription?: string; translation?: string };
    dates: PartialDate[];
    citation: string | null;
    note: string | null;
};
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
export const metricRecordKinds: Record<
    Exclude<RecordKind, 'RevisionHousehold'>,
    string
> = {
    BirthBaptism: 'Нараджэнні і хрышчэнні',
    Marriage: 'Шлюбы',
    DeathBurial: 'Смерці і пахаванні',
};
export const recordKinds: Record<RecordKind, string> = {
    ...metricRecordKinds,
    RevisionHousehold: 'Двор',
};
export const recordTitles: Record<RecordKind, string> = {
    BirthBaptism: 'Нараджэнне і хрышчэнне',
    Marriage: 'Шлюб',
    DeathBurial: 'Смерць і пахаванне',
    RevisionHousehold: 'Двор',
};
export const dateEvents: Record<string, string> = {
    Unspecified: 'Падзея невядомая',
    Birth: 'Нараджэнне',
    Baptism: 'Хрышчэнне',
    Marriage: 'Шлюб',
    Death: 'Смерць',
    Burial: 'Пахаванне',
};

export function parishConfessions(parish?: Parish): ConfessionPeriod[] {
    return (parish?.confessions ?? []).map((row) => ({ ...row }));
}
export function confessionSummary(parish: Parish): string {
    const periods = parishConfessions(parish);
    return periods.length
        ? periods
              .map(
                  (row) =>
                      `${row.confession}${row.from_year ? ` з ${row.from_year} г.` : ''}`,
              )
              .join(' · ')
        : 'Канфесія не пазначаная';
}

export type Surname = {
    id: number;
    name_be: string | null;
    name_ru: string | null;
    name_pl: string | null;
    alternative_names: { name: string; language?: string | null }[];
    parishes?: Parish[];
};
