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
import {getString} from 'core/str';

const POLL_MS = 3000;

/**
 * When this browser first saw the session's progress, kept across the page's reloads.
 *
 * Storage can be unavailable, for example in a private window; the estimate then starts again
 * after each reload.
 *
 * @param {Number} sessionid
 * @param {Number} completed calls completed now
 * @returns {{time: Number, completed: Number}}
 */
const firstSeen = (sessionid, completed) => {
    const key = `tool_promptcoach_progress_${sessionid}`;
    const now = {time: Date.now(), completed};
    try {
        const stored = JSON.parse(window.sessionStorage.getItem(key));
        // A run that started again counts from zero.
        if (stored && stored.completed <= completed) {
            return stored;
        }
        window.sessionStorage.setItem(key, JSON.stringify(now));
    } catch (e) {
        // Without storage the estimate is per page load.
    }
    return now;
};

/**
 * Show how long the rest should take, from the rate of calls since the progress was first seen.
 *
 * @param {HTMLElement} region
 * @param {{time: Number, completed: Number}} start
 * @param {Object} progress
 */
const showEstimate = (region, start, progress) => {
    const done = progress.completed - start.completed;
    const elapsed = Date.now() - start.time;
    if (!region || done < 2 || elapsed <= 0 || progress.completed >= progress.total) {
        return;
    }
    const minutes = Math.ceil((progress.total - progress.completed) * elapsed / done / 60000);
    const promise = minutes <= 1
        ? getString('timeleft_lessthanminute', 'tool_promptcoach')
        : getString('timeleft', 'tool_promptcoach', minutes);
    promise.then((text) => {
        region.textContent = text;
        return text;
    }).catch(Notification.exception);
};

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
    const start = firstSeen(sessionid, lastcompleted);
    const eta = root.querySelector('[data-region="eta"]');

    const poll = () => {
        getProgress(sessionid).then((progress) => {
            if (bar) {
                const percent = progress.total ? Math.round(100 * progress.completed / progress.total) : 0;
                bar.setAttribute('aria-valuenow', progress.completed);
                bar.querySelector('.progress-bar').style.width = `${percent}%`;
                bar.querySelector('[data-region="progresstext"]').textContent =
                    `${progress.stage} ${progress.completed} / ${progress.total}`.trim();
            }
            showEstimate(eta, start, progress);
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
