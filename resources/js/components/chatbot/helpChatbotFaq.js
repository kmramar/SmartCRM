/**
 * SmartCRM basic help chatbot knowledge base and lightweight
 * keyword matcher. This is a rule-based FAQ assistant, not an AI:
 * answers are predefined text matched locally in the browser.
 */

export const FALLBACK_MESSAGE =
    "I'm sorry, I couldn't understand your question. Please select one of the suggested questions or try asking in a different way.";

export const WELCOME_MESSAGE =
    "Hello! I'm the SmartCRM Assistant. I can help with basic questions about using SmartCRM — workspaces, leads, contacts, companies, deals, tasks, activities, reports, and settings. Pick a suggested question below or type your own.";

export const FAQ_ENTRIES = [
    {
        id: 'what-is-smartcrm',
        category: 'General help',
        question: 'What is SmartCRM?',
        keywords: ['what is smartcrm', 'what does smartcrm do', 'about smartcrm', 'smartcrm', 'crm system', 'what is this app'],
        answer:
            'SmartCRM is a customer relationship management tool for your team. It brings together leads, contacts, companies, deals, tasks, activities, and reports inside a workspace (your organization), with role-based permissions so each member sees what they are allowed to access.',
    },
    {
        id: 'navigate-dashboard',
        category: 'General help',
        question: 'How do I navigate the dashboard?',
        keywords: ['navigate the dashboard', 'navigation', 'dashboard menu', 'sidebar', 'how to use the dashboard', 'where is everything', 'main menu'],
        answer:
            'Use the dark sidebar on the left: Dashboard, Leads, Contacts, Companies, Deals, Tasks, Activities, and Reports under Workspace; Teams, Members, Roles & Permissions, and Organization Settings under Manage (shown only if your role allows them); and Profile/Account Settings under Account. The header holds global search, notifications, and your profile menu.',
    },
    {
        id: 'switch-workspace',
        category: 'General help',
        question: 'How do I switch workspaces?',
        keywords: ['switch workspace', 'change workspace', 'switch organization', 'change organization', 'multiple workspaces', 'workspace switcher'],
        answer:
            'Click the workspace name at the top of the sidebar (just below the SmartCRM logo). Your other active workspaces are listed there — selecting one switches the whole app to that workspace\'s data. You can only switch to workspaces where you are an active member.',
    },
    {
        id: 'update-profile',
        category: 'General help',
        question: 'How do I update my profile?',
        keywords: ['update my profile', 'edit profile', 'change my name', 'profile settings', 'my profile'],
        answer:
            'Open Profile from the Account section in the sidebar (or "My profile" in the header profile menu). There you can update your name. Changes apply to your user account across all your workspaces.',
    },
    {
        id: 'organization-settings',
        category: 'General help',
        question: 'How do I manage organization settings?',
        keywords: ['organization settings', 'organisation settings', 'manage organization', 'change timezone', 'default currency settings', 'organization name'],
        answer:
            'Go to Organization Settings in the sidebar\'s Manage section. Organization admins can change the workspace name, timezone, and default currency there. The timezone affects dates and greeting times on the dashboard; the default currency is used for new deals and reports. This page is only available to members with the organization settings permission.',
    },
    {
        id: 'manage-account',
        category: 'General help',
        question: 'How do I manage my account?',
        keywords: ['manage my account', 'account settings', 'change password', 'change my password', 'update password', 'change email', 'password', 'account security'],
        answer:
            'Open Account Settings from the sidebar\'s Account section (or "Account settings" in the header profile menu). There you can change your account email and your password. Changing your email will require re-verification before the new address is fully trusted.',
    },
    {
        id: 'global-search',
        category: 'General help',
        question: 'How do I use global search?',
        keywords: ['global search', 'use search', 'search bar', 'search anything', 'find a record', 'search leads contacts'],
        answer:
            'Click the search box in the header (or press Ctrl+K / Cmd+K) and type at least 2 characters. Results from Leads, Contacts, Companies, and Deals appear grouped by module — click a result to open that record. Search only returns records in your active workspace that your role allows you to view.',
    },
    {
        id: 'notifications',
        category: 'General help',
        question: 'How do I check notifications?',
        keywords: ['check notifications', 'notification bell', 'unread notifications', 'notification', 'notifications'],
        answer:
            'Click the bell icon in the header. The badge shows your unread count for the current workspace. Clicking a notification marks it read and opens the related record when available; "Mark all read" clears the unread count. Notifications are created for assignments and invitations, and persist between logins.',
    },
    {
        id: 'create-lead',
        category: 'CRM modules',
        question: 'How do I create a Lead?',
        keywords: ['create a lead', 'add a lead', 'new lead', 'create lead', 'add lead'],
        answer:
            'Open Leads in the sidebar and click "Add lead". Fill in the person\'s name, email, phone, company, source, and status, optionally assign an owner and team, then save. Assigning a lead to another member requires the leads assign permission.',
    },
    {
        id: 'manage-leads',
        category: 'CRM modules',
        question: 'How do I manage Leads?',
        keywords: ['manage leads', 'edit a lead', 'update a lead', 'delete a lead', 'lead status', 'leads list', 'leads'],
        answer:
            'On the Leads page you can search by name, company, email, or phone, and filter by status, source, and owner. Open a lead to view or edit its details, change its status (new, contacted, qualified, unqualified, converted), reassign its owner, or delete it — depending on your role\'s permissions.',
    },
    {
        id: 'add-contact',
        category: 'CRM modules',
        question: 'How do I add a Contact?',
        keywords: ['add a contact', 'create a contact', 'new contact', 'add contact'],
        answer:
            'Open Contacts and click "Add contact". Enter the person\'s name, email, phone, and job title, set an owner if needed, and optionally link them to one or more companies (one can be marked primary). Contacts can also be created when converting a lead.',
    },
    {
        id: 'manage-contacts',
        category: 'CRM modules',
        question: 'How do I manage Contacts?',
        keywords: ['manage contacts', 'edit a contact', 'update a contact', 'delete a contact', 'contact companies', 'contacts list', 'contacts'],
        answer:
            'On the Contacts page, use the Contacts and Companies tabs to switch between people and companies. You can search and filter records, open one to edit its details, owner, or company associations, and delete it if your role permits. Records you cannot access under your record scope (own/team/organization) will not appear.',
    },
    {
        id: 'create-company',
        category: 'CRM modules',
        question: 'How do I create a Company?',
        keywords: ['create a company', 'add a company', 'new company', 'create company', 'add company'],
        answer:
            'Open Contacts, switch to the Companies tab, and click "Add company". Fill in the company name, website, industry, phone, and email, set an owner if needed, then save. Companies are linked to contacts so you can see the people at each account.',
    },
    {
        id: 'manage-companies',
        category: 'CRM modules',
        question: 'How do I manage Companies?',
        keywords: ['manage companies', 'edit a company', 'update a company', 'delete a company', 'companies list', 'company industry', 'companies'],
        answer:
            'On the Contacts page\'s Companies tab you can search companies by name or industry and filter by status. Open a company to edit its details, owner, or linked contacts, or delete it if your role allows. The same record-scope rules as contacts apply.',
    },
    {
        id: 'create-deal',
        category: 'CRM modules',
        question: 'How do I create a Deal?',
        keywords: ['create a deal', 'add a deal', 'new deal', 'create deal', 'add deal', 'open a deal'],
        answer:
            'Open Deals and click "Create Deal". Choose a pipeline and stage, link a company and a primary contact (the contact must belong to that company), add the expected amount and currency, set an owner and priority, then save. Deals starting in a won or lost stage are marked closed automatically.',
    },
    {
        id: 'manage-deal-stages',
        category: 'CRM modules',
        question: 'How do I manage Deal stages?',
        keywords: ['manage deal stages', 'deal stages', 'move a deal', 'change deal stage', 'pipeline stages', 'drag deal', 'stage column'],
        answer:
            'On the Deals page, deals are arranged in pipeline stage columns. Drag a deal card to another column to move its stage, or open the deal and change its stage in the edit form. Moving every deal to a won or lost stage sets its closed date; pipelines and their stages are provisioned automatically for new workspaces.',
    },
    {
        id: 'create-task',
        category: 'CRM modules',
        question: 'How do I create a Task?',
        keywords: ['create a task', 'add a task', 'new task', 'create task', 'add task'],
        answer:
            'Open Tasks and click "Create Task". Set a title, due date and time, and priority, assign it to yourself or a teammate, and optionally link a contact, company, or deal. Assigning to someone else requires the tasks assign permission.',
    },
    {
        id: 'manage-tasks',
        category: 'CRM modules',
        question: 'How do I manage Tasks?',
        keywords: ['manage tasks', 'edit a task', 'complete a task', 'reopen a task', 'delete a task', 'my tasks', 'task list', 'tasks'],
        answer:
            'The Tasks page has tabs for all work items, My Tasks, and Calendar. You can search and filter by status, priority, and assignee, open a task to edit it, mark it complete or reopen it, or delete it. Overdue tasks are highlighted so nothing slips.',
    },
    {
        id: 'manage-activities',
        category: 'CRM modules',
        question: 'How do I manage Activities?',
        keywords: ['manage activities', 'log an activity', 'add an activity', 'activity history', 'activities list', 'activities'],
        answer:
            'Open Activities and click "Create Activity". Record a call, email, meeting, or note with its date, optional duration and outcome, priority, and owner. Contact, company, and deal links are independent — you can attach any combination or none. Activities appear in the Activities tab and Calendar alongside tasks.',
    },
    {
        id: 'use-calendar',
        category: 'CRM modules',
        question: 'How do I use Calendar?',
        keywords: ['use calendar', 'calendar view', 'calendar tab', 'tasks calendar', 'see tasks by date'],
        answer:
            'Open Activities (or Tasks) and switch to the Calendar tab. Tasks and activities are placed on the calendar by their due dates/times in your workspace timezone; click an item to view or edit it. There is no separate calendar page — it lives in this tab.',
    },
    {
        id: 'view-reports',
        category: 'CRM modules',
        question: 'How do I view Reports?',
        keywords: ['view reports', 'reports page', 'analytics reports', 'open reports', 'reports'],
        answer:
            'Open Reports in the sidebar. There are eight reports — Pipeline, Revenue, Forecast, Leads, Contacts, Team, Tasks, and Activities — each with summary cards, charts, and a data table. Use the period, owner, team, and currency filters to narrow the results. Viewing reports requires the reports.view permission.',
    },
    {
        id: 'export-reports',
        category: 'CRM modules',
        question: 'How do I export reports?',
        keywords: ['export reports', 'export report', 'download report', 'reports csv', 'export to csv', 'export'],
        answer:
            'On the Reports page, set your filters for the current tab and click Export. The report downloads as a CSV file containing the same summary and breakdown for that tab. Exporting requires the reports.export permission, and amounts are grouped by currency — values are never converted or summed across currencies.',
    },
    {
        id: 'manage-team-members',
        category: 'CRM modules',
        question: 'How do I manage Team Members?',
        keywords: ['manage team members', 'team management', 'create a team', 'add member to team', 'teams', 'assign team manager'],
        answer:
            'Two related pages: Team Management (sidebar Manage section) creates teams, sets a manager, and adds/removes members; Members lists everyone in the workspace with their roles and active/suspended status. Both require the matching manage permissions in your role, so some members will only see read-only views or no entry at all.',
    },
    {
        id: 'invite-member',
        category: 'CRM modules',
        question: 'How do I invite a member?',
        keywords: ['invite a member', 'invite someone', 'invite user', 'send invitation', 'add a new member'],
        answer:
            'Go to Members (sidebar Manage section) and use Invite — this requires the members.manage permission. Enter the person\'s email to create a pending invitation valid for 7 days. The invitee accepts it from the invitation acceptance page using the token provided through your deployment\'s invitation channel (tokens are never shown in the app for security). If that email already has a SmartCRM account, they also receive an in-app notification.',
    },
    {
        id: 'roles-permissions',
        category: 'CRM modules',
        question: 'How do I manage Roles and Permissions?',
        keywords: ['roles and permissions', 'manage roles', 'permissions matrix', 'record scope', 'custom role', 'role permissions'],
        answer:
            'Open Roles & Permissions in the sidebar\'s Manage section. New workspaces start with Organization Admin, Manager, and Team Member roles; admins with the right permission can create custom roles, tick permissions per module (view, create, edit, delete, assign, export), and set a record scope — own records only, team records, or the whole organization. For safety you cannot grant permissions you do not hold yourself, and the built-in system roles cannot be deleted.',
    },
];

export function normalizeText(text) {
    return String(text ?? '')
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^\p{L}\p{N}\s]/gu, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

function stemToken(token) {
    return token.replace(/(ing|ed)$/, '').replace(/e$/, '');
}

function scoreEntry(input, inputTokens, entry) {
    let score = 0;
    const phrases = [entry.question, ...(entry.keywords ?? [])];

    for (const phrase of phrases) {
        const normalizedPhrase = normalizeText(phrase);

        if (!normalizedPhrase) {
            continue;
        }

        if (input === normalizedPhrase) {
            score += 1000 + normalizedPhrase.length;
        } else if (input.includes(normalizedPhrase)) {
            score += 100 + normalizedPhrase.length * 4;
        }
    }

    const questionTokens = new Set(
        normalizeText(entry.question).split(' ').filter(Boolean).map(stemToken),
    );
    let overlappingTokens = 0;

    for (const token of inputTokens) {
        if (questionTokens.has(stemToken(token))) {
            overlappingTokens += 1;
        }
    }

    // Require at least three shared question words so incidental
    // matches on common words ("what is the weather?") do not win.
    if (overlappingTokens >= 3) {
        score += overlappingTokens * 3;
    }

    return score;
}

/**
 * Returns the best-matching FAQ entry, or null when nothing
 * matches confidently enough.
 */
export function findAnswer(rawInput) {
    const input = normalizeText(rawInput);

    if (!input) {
        return null;
    }

    const inputTokens = input.split(' ').filter(Boolean);
    let bestEntry = null;
    let bestScore = 0;

    for (const entry of FAQ_ENTRIES) {
        const score = scoreEntry(input, inputTokens, entry);

        if (score > bestScore) {
            bestScore = score;
            bestEntry = entry;
        }
    }

    return bestScore > 0 ? bestEntry : null;
}
