import { toast } from 'sonner';

const NOTICE_ROLES = { merchant: 'merchant', ie: 'IE', approver: 'approver' };

/** "Rahim (merchant)", "Karim (merchant & IE)", or "the IE" when the order has no such person. */
function noticeRecipient(notice) {
    const roles = (notice.roles || []).map((role) => NOTICE_ROLES[role] ?? role).join(' & ');
    return notice.to ? `${notice.to} (${roles})` : `the ${roles}`;
}

/** "A", "A and B", "A, B and C". */
function joinNames(names) {
    return names.length <= 1 ? names.join('') : `${names.slice(0, -1).join(', ')} and ${names.at(-1)}`;
}

/**
 * The toast after saving something that emails people, from the
 * `notifications` the server sends back ({ to, roles, sent } per recipient):
 * { tone: 'success' | 'warning', text }. `done` says what was saved, e.g.
 * "CAD entry created".
 */
export function noticeToast(done, notifications = []) {
    const sent = notifications.filter((notice) => notice.sent).map(noticeRecipient);
    const failed = notifications.filter((notice) => !notice.sent).map(noticeRecipient);

    if (failed.length > 0) {
        return {
            tone: 'warning',
            text: `${done}, but the email to ${joinNames(failed)} could not be sent.${sent.length ? ` Emailed ${joinNames(sent)}.` : ''}`,
        };
    }

    return {
        tone: 'success',
        text: sent.length ? `${done}. Emailed ${joinNames(sent)}.` : `${done} successfully.`,
    };
}

/** Shows noticeToast's toast: green when every email went, amber when one did not. */
export function showNoticeToast({ tone, text }) {
    if (tone === 'warning') {
        toast.warning(text, { style: { color: '#d97706' } });
    } else {
        toast.success(text, { style: { color: '#16a34a' } });
    }
}
