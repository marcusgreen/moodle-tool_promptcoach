// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Poll the progress of a coaching session and reload the page when it finishes.
 *
 * @module     tool_promptcoach/progress
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import Notification from 'core/notification';

const POLL_MS = 3000;

/**
 * Fetch progress.
 *
 * @param {Number} sessionid
 * @returns {Promise}
 */
const getProgress = (sessionid) => fetchMany([{
    methodname: 'tool_promptcoach_get_progress',
    args: {sessionid},
}])[0];

/**
 * Start polling.
 *
 * @param {Number} sessionid
 */
export const init = (sessionid) => {
    const root = document.querySelector(`.tool_promptcoach-session[data-sessionid="${sessionid}"]`);
    if (!root) {
        return;
    }
    const bar = root.querySelector('[data-region="progress"]');
    const lastcompleted = bar ? parseInt(bar.getAttribute('aria-valuenow'), 10) : 0;

    const poll = () => {
        getProgress(sessionid).then((progress) => {
            if (bar) {
                const percent = progress.total ? Math.round(100 * progress.completed / progress.total) : 0;
                bar.setAttribute('aria-valuenow', progress.completed);
                bar.querySelector('.progress-bar').style.width = `${percent}%`;
                bar.querySelector('[data-region="progresstext"]').textContent =
                    `${progress.stage} ${progress.completed} / ${progress.total}`.trim();
            }
            if (!['queued', 'running', 'generating'].includes(progress.status)) {
                window.location.reload();
                return;
            }
            // Reload occasionally so finished iterations appear without waiting for the whole session.
            if (progress.completed - lastcompleted >= 10) {
                window.location.reload();
                return;
            }
            setTimeout(poll, POLL_MS);
            return;
        }).catch(Notification.exception);
    };
    setTimeout(poll, POLL_MS);
};
