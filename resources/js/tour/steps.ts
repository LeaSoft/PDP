export interface TourStep {
    url: string; // '{pdp}' is replaced by the tour PDP id
    target: string; // value of data-tour
    title: string;
    text: string;
    fallback?: string; // shown instead of text when the target is not found
    needsPdp?: boolean; // step is about a concrete PDP
}

export const TOUR_STEPS: TourStep[] = [
    {
        // The dashboard tab holding it (ignored where that tab doesn't exist)
        url: '/dashboard?tab=growth',
        target: 'level',
        title: 'Your professional level',
        text: 'A skill is closed when all its win criteria are done. Close enough skills in your PDPs to move to the next level.',
    },
    {
        // The dashboard tab holding it (ignored where that tab doesn't exist)
        url: '/dashboard?tab=growth',
        target: 'pdp-progress',
        title: 'PDP progress',
        text: 'Pick a PDP to see how many win criteria are closed and the status of each skill.',
        fallback:
            'When you have a PDP, the dashboard shows its progress here: how many win criteria are closed and the status of each skill.',
    },
    {
        // The dashboard tab holding it (ignored where that tab doesn't exist)
        url: '/dashboard?tab=mentees',
        target: 'pending-approvals',
        title: 'Waiting for your approval',
        text: 'Your mentees’ progress entries that wait for you. Click an entry to open it in its PDP and approve it or leave a comment.',
        fallback:
            'When a colleague adds you as a mentor, their progress entries waiting for your approval appear on the dashboard.',
    },
    {
        // My PDPs, or Mentees for someone who only mentors (not the tab left open)
        url: '/pdps?tab=first',
        target: 'pdp-lists',
        title: 'PDP List',
        text: 'My PDPs are the plans you grow with, Mentees are the plans you mentor, and Drafts are plans only you can see until you publish them.',
    },
    {
        // My PDPs, or Mentees for someone who only mentors (not the tab left open)
        url: '/pdps?tab=first',
        target: 'pdp-card',
        title: 'A PDP card',
        text: 'Click a PDP to open its page with skills, progress entries and the annex.',
        fallback:
            'You have no PDPs yet. Each PDP appears here as a card; click it to open its page.',
    },
    {
        // My PDPs, or Mentees for someone who only mentors (not the tab left open)
        url: '/pdps?tab=first',
        target: 'add-pdp',
        title: 'Create a PDP',
        text: 'Name the plan, set the priority and ETA, and pre-fill skills from templates.',
    },
    {
        url: '/pdps/{pdp}',
        target: 'pdp-actions',
        title: 'Inside a PDP',
        text: 'Mentors and Share PDP on the left; Edit PDP, Close PDP and Download Annex on the right. Below are the Skills and Progress & Annex tabs.',
        fallback:
            'When you open a PDP, its actions are at the top: Edit PDP, Close PDP and Download Annex, above the Skills and Progress & Annex tabs.',
        needsPdp: true,
    },
    {
        url: '/pdps/{pdp}',
        target: 'pdp-share',
        title: 'Mentors and sharing',
        text: 'Your mentors approve your progress entries; add or remove them in Edit PDP. Share PDP sends a copy of this plan to a colleague.',
        fallback:
            'The owner of a PDP chooses mentors in Edit PDP; they approve progress entries. Share PDP sends a copy of the plan to a colleague.',
        needsPdp: true,
    },
    {
        url: '/pdps/{pdp}',
        target: 'win-criteria',
        title: 'Win criteria',
        text: 'Click a criterion to add a progress entry for the mentor. Tick it when it’s done.',
        fallback:
            'Each skill has win criteria. Click a criterion to add a progress entry for the mentor, and tick it when it’s done.',
        needsPdp: true,
    },
    {
        url: '/pdps/{pdp}',
        target: 'eta-status',
        title: 'ETA and status',
        text: 'Each skill has a priority, an ETA and a status: Planned, In Progress, Done or Blocked.',
        fallback:
            'Each skill has a priority, an ETA and a status: Planned, In Progress, Done or Blocked. An overdue ETA turns red.',
        needsPdp: true,
    },
    {
        url: '/pdps/{pdp}?tab=annex',
        target: 'annex-skills',
        title: 'Annex: skills on the left',
        text: 'The annex collects the approved progress entries of a PDP. Jump to a skill from this list.',
        fallback:
            'The Progress & Annex tab of a PDP shows its approved progress entries, skill by skill.',
        needsPdp: true,
    },
    {
        url: '/pdps/{pdp}?tab=annex',
        target: 'annex-criterion',
        title: 'Progress entries',
        text: 'Each criterion collects its approved entries. “Add Entry” adds a new one for the mentor.',
        fallback:
            'Each criterion collects its approved entries; the owner adds new ones with “Add Entry”.',
        needsPdp: true,
    },
    {
        url: '/pdps/{pdp}?tab=annex',
        target: 'annex-download',
        title: 'Download the annex',
        text: 'Download the annex as a document for your review.',
        fallback:
            'When a PDP has skills, you can download its annex as a document for your review.',
        needsPdp: true,
    },
    {
        url: '/pdps?tab=mentees',
        target: 'mentee-approvals',
        title: 'As a mentor: approve or return',
        text: 'Your mentees’ entries waiting for you come first: approve one, or return it with what should be changed.',
        fallback:
            'When you mentor someone, the Mentees tab starts with their entries waiting for your approval.',
    },
    {
        url: '/pdps/templates',
        target: 'templates',
        title: 'Skill Templates',
        text: 'Ready-made sets of skills with win criteria. Add a template’s skills to your PDP.',
        fallback:
            'Ready-made sets of skills with win criteria appear here. Add a template’s skills to your PDP.',
    },
    {
        url: '/dashboard',
        target: 'header-tools',
        title: 'Theme and notifications',
        text: 'Switch the theme, open the documentation and see notifications about approvals and new entries.',
    },
    {
        url: '/dashboard',
        target: 'tour-button',
        title: 'That’s it!',
        text: 'You can start this tour again any time from here.',
        fallback:
            'You can start this tour again any time from “Product tour” in the menu.',
    },
];
