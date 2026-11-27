# Plan: make Prompt coach available to teachers from question editing

## Goal
A teacher editing an AIText question can open Prompt coach for that question in one click, run a
session, and save the improved prompt as a new question version, without visiting Site
administration and without needing a site-level role.

Today every page calls `admin_externalpage_setup('tool_promptcoach')` and checks
`tool/promptcoach:use` in the **system** context, which only managers have. The session list shows
every session on the site. The setup page asks for course, then category, then question. All of
this assumes a site admin.

## Entry points (where the teacher finds it)

1. **Question bank action menu** (main entry point). Add a "Tune prompt with Prompt coach"
   item to the Edit menu of each AIText question.
   - Implement in `qtype_aitext` with `qtype_aitext::get_extra_question_bank_actions()`
     (`question/classes/local/bank/edit_menu_column.php` adds these to the menu). Return the item
     only when `tool_promptcoach` is installed
     (`core_component::get_component_directory('tool_promptcoach')`), the user has
     `tool/promptcoach:use` in the question's context, and has edit access to the question.
   - The action URL is
     `/admin/tool/promptcoach/setup.php?questionid=<id>&returnurl=<bank url>`.
   - qtype_aitext has the same maintainer, so a small change there is the simplest route. If that
     change is not wanted, see the alternative below.
2. **Question edit form**. Add a link or button "Tune this prompt with Prompt coach" in the
   `responsetest` section of `edit_aitext_form.php`, next to the sample responses it uses as cases.
   - Show it only when editing a saved question (`$this->question->id` is set), under the same
     conditions as (1).
   - Open it in a new tab so the teacher does not lose unsaved edits. Show a short note that
     Prompt coach uses the last saved version.
3. **Course navigation** (optional). `tool_promptcoach_extend_navigation_course()` in `lib.php`
   adds "Prompt coach sessions" under course More, for users with the capability in that course.
   The link opens the session list filtered to that course.

**Alternative to changing qtype_aitext:** a small companion plugin `qbank_promptcoach` whose
`plugin_feature::get_question_actions()` returns a `question_action_base` that returns null for
non-AIText questions. It is fully decoupled, but it is one more plugin to install and enable, and
it cannot add anything to the edit form. Use it only if the qtype_aitext change is rejected.

## Permissions

- Change `tool/promptcoach:use` in `db/access.php`:
  - `contextlevel` → `CONTEXT_COURSE` (so it can be overridden per course or category).
  - Archetypes: `editingteacher` and `manager` → `CAP_ALLOW`.
  - Keep `RISK_CONFIG | RISK_PERSONAL`. Add `RISK_SPAM` if needed: sessions spend money on AI
    providers.
  - Bump the version so the capability definition updates. Existing role assignments keep their
    current values, so add an upgrade note telling admins to review the capability.
- Add `tool/promptcoach:manageall` (system, manager only). It allows viewing or deleting other
  users' sessions and using the existing admin pages.
- Add a site setting `tool_promptcoach/teacheraccess` (default **off**) as a master switch.
  Admins must opt in, because teachers would be spending provider budget.
- Check permissions in the **question's context**, `context::instance_by_id($session->contextid)`.
  It is already stored on the session. Since Moodle 5.0 this is a module context (a qbank module).
  Use `require_login($course, false, $cm)` for that module, then
  `require_capability('tool/promptcoach:use', $context)`.
- Starting a session also needs `question_require_capability_on($questionid, 'edit')` or `'use'`.
  Applying already requires `'edit'` (`applier::require_can_apply()`).
- Ownership: a teacher sees and acts only on their own sessions (`usermodified = $USER->id`),
  unless they have `manageall`. Check this in one helper,
  `session_manager::require_access($session)`, and call it from every page and from
  `external\get_progress`.

## Page context and navigation

- Add a helper `tool_promptcoach\local\page_setup::for_session($session)` /
  `::for_question($questionid)`:
  - If the user arrived from the admin tree (no `questionid`/`returnurl`, has `manageall`), keep
    `admin_externalpage_setup()`.
  - Otherwise call `require_login()` on the qbank module, set the `$PAGE` context to the module
    context, use `$PAGE->set_pagelayout('admin')` or `'incourse'`, and add a breadcrumb back to
    the question bank.
- Pass `returnurl` (a local URL, `PARAM_LOCALURL`) through setup → cases → view → apply. Each page
  gets a "Back to question bank" button. After apply, redirect to `returnurl` with a success
  notification that names the new version.
- Replace `admin_externalpage_setup` in `setup.php`, `cases.php`, `view.php`, `index.php`,
  `models.php` with the helper. `models.php` and `settings.php` stay admin-only.

## Simplified setup for teachers

- `setup.php?questionid=N`: skip the course and category selectors. Show the question name
  (read-only), the session name defaulted to "<question name> – <date>", and the models.
- **Models**: teachers should not have to understand provider instances.
  - New admin settings `defaultcoachid`, `defaulttargetid` and `defaultjudgeid` (chosen from
    `provider_finder::get_providers()`). Optionally add `teachercanchoosemodels` (default off).
  - When it is off, the model fields are hidden and the defaults are used. When it is on, the
    current selectors are shown.
  - If no defaults are configured, show a clear message ("Ask your administrator to set default
    models for Prompt coach") instead of the form.
  - The target model should default to whichever provider AIText actually uses for marking, so
    the tuned prompt matches production. Read it from qtype_aitext config if available.
- **Advanced settings** (iterations, patience, repeats, holdout %, markscheme editing) go in a
  collapsed "Advanced" section with the site defaults. Teachers see clamped ranges.
- Keep the course → category → question flow for the admin entry point.

## Cost and abuse limits

Teachers can now start paid jobs, so:
- Settings `maxcallsteacher` (per session, lower than `maxcalls`) and `maxsessionsperday` (per
  user). Enforce both in `session_manager::create()` and before queueing the coaching task.
- One running/queued session per user at a time (check status in `session_manager`).
- Show the existing cost estimate prominently before "Start", as calls plus approximate tokens.
- Core AI rate limits are bypassed (see README). Document this for admins and rely on the limits
  above.

## Session list

- `index.php` filters by `usermodified = $USER->id` unless the user has `manageall`. It accepts an
  optional `courseid` or `questionid` filter and shows a "Question" column linking back to the bank.
- On the AIText edit form or action menu, show "Resume session (status)" instead of "Start" if the
  user already has an unfinished session for that question bank entry.

## Applying

- `allowapply` stays the site-wide gate. Add a separate `allowapplyteacher` setting, or document
  that `allowapply` now applies to teachers too.
- Apply already saves a new version and refuses if the question changed. Make the
  `err_applyquestionchanged` message tell the teacher what to do ("The question was edited after
  this session started. Start a new session.").
- After apply, offer "Open the new version in the editor" and "Back to question bank".

## Privacy

- Sessions now belong to non-system contexts. Update `classes/privacy/provider.php`:
  - `get_contexts_for_userid()` returns the module contexts where the user has sessions
    (`session.contextid`).
  - `get_users_in_context()`, `export_user_data()` and `delete_data_for_*()` work per context
    instead of only the system context.
- Case responses written by teachers may contain personal data. Export them with the session.
- Add a scheduled cleanup task that deletes sessions whose `contextid` no longer exists (the
  qbank module was deleted), so no orphaned personal data is left. The applier already handles
  missing questions.

## Web service

- `external\get_progress`: validate the session's context instead of the system context, then
  call `session_manager::require_access()`.
- `db/services.php` already has `'ajax' => true` and `capabilities => 'tool/promptcoach:use'`;
  no change needed beyond the context check.

## Language strings (en + de)

New: action menu label, edit form link and note, teacher access settings and descriptions,
default model settings, limit settings and errors, "Back to question bank", "Resume session",
"No default models configured", new capability names (`promptcoach:manageall`).
Add the matching strings in `qtype_aitext` for its link (or reuse the tool's strings via
`get_string(..., 'tool_promptcoach')`).

## Tests

- PHPUnit
  - `session_manager::require_access()`: owner, other teacher, manager.
  - Capability in the module context: allowed for an editingteacher in the course, refused in
    another course.
  - Limits: max sessions per day, one active session, teacher call cap.
  - Privacy provider with module contexts.
  - `get_progress` refuses other users' sessions.
  - qtype_aitext: `get_extra_question_bank_actions()` returns the item only when the tool is
    installed, the setting is on and the user has the capability.
- Behat (`@tool_promptcoach @javascript`)
  - Teacher opens the question bank, sees "Tune prompt" on an AIText question but not on a
    multichoice question, opens setup with the question preselected, and returns to the bank.
  - Teacher without the capability, or with `teacheraccess` off, sees no menu item.
  - Teacher cannot open another teacher's session by changing `id` in the URL.
  - Use a fake LLM client (`local\llm_client::$factory`) through a Behat step so no real
    providers are called.

## Milestones

1. **Permissions core**: capability changes, `manageall`, `teacheraccess` setting,
   `require_access()`, page setup helper, owner-filtered index, web service context. Version bump
   + upgrade note. PHPUnit.
2. **Teacher setup flow**: `questionid`/`returnurl` handling, default models settings, collapsed
   advanced settings, back links.
3. **Limits**: teacher call cap, daily session cap, one active session.
4. **Entry points**: qtype_aitext action menu item + edit form link (separate qtype_aitext PR,
   behind `class_exists`/component checks so it works without the tool); optional course
   navigation.
5. **Privacy + cleanup**: per-context privacy provider, orphan session cleanup.
6. **Behat + docs**: Behat scenarios, README section "For teachers", admin setup checklist
   (enable teacher access, choose default models, set limits, review capability).

## Open questions

- Should teachers choose models, or only use the admin defaults? (Plan: defaults, with an opt-in
  setting.)
- Should the default target model be read from qtype_aitext's configured provider, so teachers
  always tune for the model that actually marks?
- Teacher-specific apply setting, or reuse `allowapply`?
- Should the qtype_aitext change go ahead, or should the companion `qbank_promptcoach` plugin be
  used instead?
