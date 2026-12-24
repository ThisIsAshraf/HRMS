export interface OrgNode {
    id: number;
    uuid: string;
    employee_number: string;
    full_name: string;
    preferred_name: string | null;
    has_photo: boolean;
    photo_url: string | null;
    company_id: number;
    company_name: string;
    legal_entity_code: string;
    department_id: number | null;
    department_name: string;
    department_code: string;
    job_title: string;
    branch_name: string;
    primary_manager_id: number | null;
    secondary_managers: Array<{ manager_id: number; reporting_type: string }>;
}

export interface OrgChartConfig {
    template: 'executive_pill' | 'corporate_banner' | 'horizontal_pill' | 'department';
    layout: 'tree' | 'department';
    headline: string;
    subtitle: string;
    canvas_bg_color: string;
    secondary_color: string;
    show_photo: boolean;
    show_title: boolean;
    show_department: boolean;
    show_emp_id: boolean;
    show_report_count: boolean;
    show_dotted_line: boolean;
    default_depth: number;
    card_accent_color: string;
    default_department_id: string;
    department_order?: number[];
}

export const getOrgInitials = (name: string): string => {
    const parts = name.trim().split(/\s+/);
    return ((parts[0]?.[0] ?? '') + (parts[1]?.[0] ?? '')).toUpperCase();
};

export const getSecondaryManagerNames = (
    node: OrgNode,
    nodeMap: Map<number, OrgNode>,
): string[] => {
    return node.secondary_managers
        .map((s) => {
            const m = nodeMap.get(s.manager_id);
            return m ? `${m.full_name} (${s.reporting_type.replace('_', ' ')})` : null;
        })
        .filter((v): v is string => v !== null);
};
