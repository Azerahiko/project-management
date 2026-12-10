import type { User } from './auth';

export * from './auth';

export type Role = {
    id: number;
    name: string;
    label: string;
    guard_name: string;
    permissions?: Permission[];
    created_at: string;
    updated_at: string;
};

export type Permission = {
    id: number;
    name: string;
    guard_name: string;
    created_at: string;
    updated_at: string;
};

export type ProjectStatus =
    | 'draft'
    | 'active'
    | 'on_hold'
    | 'completed'
    | 'archived';
export type ProjectPriority = 'low' | 'medium' | 'high' | 'critical';
export type Specialization = 'frontend' | 'backend' | 'fullstack' | 'ui_ux';

export type ProjectRole =
    | 'owner'
    | 'manager'
    | 'developer'
    | 'frontend'
    | 'backend'
    | 'fullstack'
    | 'ui_ux'
    | 'reviewer'
    | 'client';

export type TaskStatus = 'todo' | 'in_progress' | 'review' | 'done';
export type TaskPriority = 'low' | 'medium' | 'high' | 'urgent';

export interface TaskStatusOption {
    value: TaskStatus;
    label: string;
    color: string;
}

export interface TaskPriorityOption {
    value: TaskPriority;
    label: string;
    color: string;
}

export type Task = {
    id: number;
    project_id: number;
    title: string;
    description: string | null;
    status: TaskStatus;
    status_label: string;
    status_color: string;
    priority: TaskPriority;
    priority_label: string;
    priority_color: string;
    assignee_id: number | null;
    creator_id: number;
    start_date: string | null;
    due_date: string | null;
    completed_at: string | null;
    assignee?: User;
    creator?: User;
    project?: {
        id: number;
        name: string;
    };
    review_status?: 'approved' | 'revision' | 'rejected' | null;
    can_update?: boolean;
    can_review?: boolean;
    can_delete?: boolean;
    can_restore?: boolean;
    can_force_delete?: boolean;
    can_start_work?: boolean;
    can_submit_review?: boolean;
    is_review_locked?: boolean;
    can_decide_review?: boolean;
    is_overdue?: boolean;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
};

export type TaskComment = {
    id: number;
    task_id: number;
    user_id: number;
    content: string;
    decision_type?: 'approved' | 'revision' | 'rejected' | null;
    created_at: string;
    updated_at: string;
    user?: User;
    can_update?: boolean;
    can_delete?: boolean;
};

export type ProjectComment = {
    id: number;
    project_id: number;
    user_id: number;
    content: string;
    author_name: string;
    author_avatar: string | null;
    author_initials: string;
    created_at: string;
    updated_at: string;
    can_update: boolean;
    can_delete: boolean;
};

export type TaskActivity = {
    id: number;
    task_id: number;
    user_id: number | null;
    activity_type: string;
    field: string | null;
    old_value: string | null;
    new_value: string | null;
    description: string;
    from_assignee_id?: number | null;
    to_assignee_id?: number | null;
    metadata?: Record<string, unknown> | null;
    created_at: string;
    user?: User;
    task?: {
        id: number;
        title: string;
        project_id: number;
        url: string;
    };
};

export type TaskFilters = {
    search: string;
    status: string;
    priority: string;
    assignee_id: string;
    project_id: string;
    sort_by: string;
    sort_direction: 'asc' | 'desc';
    page: number;
    per_page: number;
};

export type PaginatedResponse<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        from: number | null;
        last_page: number;
        path: string;
        per_page: number;
        to: number | null;
        total: number;
    };
};

export interface ProjectStatusOption {
    value: ProjectStatus;
    label: string;
    color: string;
}

export interface ProjectPriorityOption {
    value: ProjectPriority;
    label: string;
    color: string;
}

export interface ProjectRoleOption {
    value: ProjectRole;
    label: string;
}

export type ActiveProjectTask = {
    id: number;
    title: string;
    status: string;
    status_label: string;
    status_color: string;
    assignee: {
        id: number;
        name: string;
        initials: string;
        avatar: string | null;
    } | null;
};

export type Project = {
    id: number;
    name: string;
    description: string | null;
    status: ProjectStatus;
    status_label: string;
    status_color: string;
    priority: ProjectPriority;
    priority_label: string;
    priority_color: string;
    start_date: string | null;
    end_date: string | null;
    owner_id: number;
    owner?: User;
    reviewer_id?: number;
    reviewer?: User;
    members_count?: number;
    members?: ProjectMember[];
    tasks_count?: number;
    completed_tasks_count?: number;
    progress_percent?: number;
    active_tasks?: ActiveProjectTask[];
    tasks?: Task[];
    can_update?: boolean;
    can_delete?: boolean;
    can_manage_members?: boolean;
    can_upload_files?: boolean;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
};

export type ProjectMember = {
    id: number;
    project_id: number;
    user_id: number;
    role: ProjectRole;
    role_label: string;
    project_role?: ProjectRole;
    project_role_label?: string;
    specialization?: Specialization | null;
    specialization_label?: string;
    joined_at: string;
    user?: User;
    is_owner: boolean;
    created_at: string;
    updated_at: string;
};

export type ProjectFile = {
    id: number;
    project_id: number;
    original_name: string;
    mime_type: string;
    size: number;
    uploaded_by: number | null;
    created_at: string | null;
    updated_at: string | null;
    deleted_at: string | null;
    uploader?: User | null;
};

export type ProjectFilters = {
    search: string;
    status: string;
    priority: string;
    owner_id: string;
    sort_by: string;
    sort_direction: 'asc' | 'desc';
    page: number;
    per_page: number;
};

export type PageProps = {
    name: string;
    app: {
        name: string;
        shortName: string;
    };
    auth: {
        user: User | null;
    };
    csrf_token: string;
    flash: {
        success: () => string | null;
        error: () => string | null;
        status?: () => string | null;
    };
    errors: Record<string, string[]>;
};

export type MenuItem = {
    label: string;
    href: string;
    icon: string;
    permission?: string;
    children?: MenuItem[];
};

export type MenuSection = {
    label: string;
    items: MenuItem[];
};

export type NotificationAction =
    | 'assigned'
    | 'comment'
    | 'status_changed'
    | 'project_member_added'
    | 'project_ownership_transferred'
    | 'user_updated';

export type NotificationData = {
    action: NotificationAction;
    task_id?: number;
    task_title?: string;
    project_id?: number;
    project_name?: string;
    comment_id?: number;
    comment_preview?: string;
    author_name?: string;
    old_status?: string;
    new_status?: string;
    role?: string;
    added_by_name?: string;
    previous_owner_name?: string;
    new_owner_name?: string;
    transferred_by_name?: string;
    changed_fields?: string;
    updated_by_name?: string;
    event_id?: string;
    url: string;
};

export type Notification = {
    id: string;
    type: string;
    data: NotificationData;
    read_at: string | null;
    created_at: string;
};

export type NotificationFilters = {
    page: number;
    per_page: number;
};

export type DeadlineUrgency = 'overdue' | 'critical' | 'warning' | 'normal';

export type UpcomingDeadline = {
    id: number;
    title: string;
    project?: { id: number; name: string } | null;
    due_date: string | null;
    deadline_urgency: DeadlineUrgency;
    priority_label?: string | null;
    priority_color?: string | null;
    status_label?: string | null;
    assignee?: {
        id: number;
        name: string;
        avatar?: string | null;
        initials?: string;
    } | null;
};

export type ProjectProgress = {
    id: number;
    name: string;
    description: string | null;
    status?: ProjectStatus;
    status_label?: string;
    priority?: ProjectPriority;
    priority_label?: string;
    start_date?: string | null;
    end_date?: string | null;
    tasks_count: number;
    completed_tasks_count: number;
    progress_percent: number;
};

export type RecentActivity = {
    id: number;
    task_id: number;
    user_id: number | null;
    activity_type: string;
    field: string | null;
    old_value: string | null;
    new_value: string | null;
    description: string;
    created_at: string;
    user?: {
        name: string;
        avatar: string | null;
        initials: string;
    };
    task?: {
        id: number;
        title: string;
        project_id: number;
        url: string;
    };
};

export type DashboardStats = {
    projects_count: number;
    my_tasks_count: number;
    active_tasks_count: number;
    overdue_count: number;
    team_members_count: number;
    notifications_unread: number;
};

export type DashboardProps = {
    stats: DashboardStats;
    tasks_by_status: Partial<Record<TaskStatus, number>>;
    upcoming_deadlines: UpcomingDeadline[];
    recent_activities: RecentActivity[];
    project_progress: ProjectProgress[];
};

export interface ChatUser {
    id: number;
    name: string;
    avatar: string | null;
    initials: string;
}

export interface ChatReplyPreview {
    id: number;
    body: string;
    user_name: string;
}

export interface ChatMessage {
    id: number;
    user_id: number;
    body: string;
    mentions: number[];
    created_at: string;
    edited_at: string | null;
    can_edit: boolean;
    can_delete: boolean;
    user: ChatUser;
    reply_to: ChatReplyPreview | null;
}

export interface ChatResponse {
    messages: ChatMessage[];
    mentionable_users: ChatUser[];
}

export type ChatMessageFilter = 'all' | 'mentions' | 'replies' | 'mine';
