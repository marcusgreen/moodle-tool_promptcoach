# Prompt coach (tool_promptcoach)

A Moodle admin tool that uses a frontier ("coach") LLM to tune the prompt of one AIText
(`qtype_aitext`) question so that a smaller, cheaper ("target") LLM marks it the way the coach
expects.

1. Pick an AIText question, a coach provider instance and a target provider instance.
2. Add test cases: your own anchor examples (for example a nonsense string that should get zero
   marks with feedback like "That is a nonsense response, zero marks"), the question's sample
   responses, and responses written by the coach. Review them before running.
3. The target model grades every case with the current prompt, exactly as AIText would. The coach
   compares the marks and feedback with the expected ones and rewrites the prompt. This repeats
   until both the score on coached cases and on unseen cases (hidden from the coach) reach the target score, the patience limit is
   reached or the iteration limit is reached.
4. The best prompt (by score on unseen cases) can be saved as a new version of the question.

Status: **alpha**. See the [user guide](docs/userdocs.md) for how to use it, and
[PLAN.md](PLAN.md) for the design and milestones.

## Working with a session
The session list (**Coaching sessions**) links to each session; every session page has a
**◄ Coaching sessions** link back to it.

- **Results**: the session page shows the score on coached and on unseen cases of each iteration, the prompt
  changes compared with the original, and every case with the expected and the target model's mark
  and feedback, the judge score and the case score. A summary row per group shows the average
  difference from the expected mark (positive means the target model marks too generously), how
  many attempts got the expected mark, the average judge score and the group score.
- **Edit settings** (session page, or **Edit** in the session list): change the name, target
  score, maximum iterations, patience, repeats and whether the coach may edit the mark scheme. The
  unseen cases percentage and number of generated cases can only be changed while the cases are a
  draft. Changing the repeats deletes the iterations, because scores from a different number of
  repeats cannot be compared. If a finished session could go on with the new settings, for
  example with a higher target score, it goes back to ready and **Resume coaching** continues from
  the best prompt so far.
- **Change models**: changing the target model or the judge deletes the iterations; changing only
  the coach keeps them.
- **Run again**: a finished session can be coached again from the original prompt with the same
  cases, settings and models. The iterations and their results are deleted first.
- **Apply**: saves the selected iteration's prompt and mark scheme as a new version of the
  question. It is not offered for iteration 0, which is the original prompt.
- **Call limit**: a session whose estimated number of AI calls is above **Maximum calls per
  session** cannot be started. The session page shows the estimate (cases × repeats × iterations)
  with links to edit the settings, edit the cases, or, for site admins, raise the limit.

## Requirements
- Moodle 5.0+
- `qtype_aitext`
- With the Moodle AI subsystem backend, at least two core AI provider instances that support
  `generate_text`. With the AI manager backend, `local_ai_manager`.

## AI backend
Like `qtype_aitext` and `assignfeedback_aif`, prompt coach can use either backend (setting
**AI backend**):

- **Moodle AI subsystem**: the coach, target and judge are core AI provider instances.
- **AI manager** (`local_ai_manager`): requests are made for purposes, and the AI manager picks the
  AI tool for each user's tenant and role, applies its quotas and logs the requests. The admin sets
  the coach, target and judge purposes. The target should be the purpose AIText marks with
  (normally *Feedback*), and the coach purpose (default *Single prompt*) must use a different,
  stronger AI tool. Nobody chooses models per session. A coaching run makes many requests, so
  check the AI manager quotas for these purposes: a quota error stops the session, which can be
  resumed later.

Existing sessions keep the backend they were created with.

## Teacher access
Teachers can coach the prompts of AIText questions they can edit, from the question bank Edit
menu ("Tune prompt with Prompt coach") or from the AIText editing form. This needs a version of
`qtype_aitext` that includes these links.

1. In the prompt coach settings, set the default coach and target model (and optionally a judge).
   Users without `tool/promptcoach:choosemodels` can only use these models.
2. Assign the **Prompt coach user** role, which the plugin creates, to teachers in a course, a
   course category or the whole site, in addition to their teacher role.

Teachers only see their own sessions. `tool/promptcoach:manageall` (managers) shows all sessions.

## Notes
- Calls go directly to the chosen provider's processor (as in tool_modelcompare) so the coach and
  target model can be different instances. They are logged in the AI action register, but core AI's
  `process_action()` rate limiting is bypassed; provider rate limits still apply.
- **System instruction**: the target model receives the same system instruction as real AIText
  grading. With `aiprovider_genericopenai`, AIText's **System instruction** setting replaces the
  provider's own instruction (an empty setting sends no system message) when the provider
  instance has **Allow plugins to override the system instruction** turned on. This needs a version
  of `qtype_aitext` that includes `qtype_aitext\ai_system_instruction`.
- Marks are shown rounded to two decimal places; the stored fractions keep seven.
- All LLM output is treated as untrusted text.

## Author
Marcus Green
