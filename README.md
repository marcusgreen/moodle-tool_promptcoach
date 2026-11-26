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
   until the score target, the patience limit or the iteration limit is reached.
4. The best prompt (by holdout score) can be saved as a new version of the question.

Status: **alpha scaffold**. See [PLAN.md](PLAN.md) for the design and milestones.

## Requirements
- Moodle 5.0+
- `qtype_aitext`
- At least two core AI provider instances that support `generate_text`.

## Notes
- Calls go directly to the chosen provider's processor (as in tool_modelcompare) so the coach and
  target model can be different instances. They are logged in the AI action register, but core AI's
  `process_action()` rate limiting is bypassed; provider rate limits still apply.
- All LLM output is treated as untrusted text.

## Author
Marcus Green
