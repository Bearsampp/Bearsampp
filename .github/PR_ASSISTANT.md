# OpenRouter PR Assistant

The shared PR assistant uses OpenRouter's free model router
(`openrouter/free`) and falls back to free OpenRouter models when the primary
model is unavailable or returns an empty response. No paid models or credits
are used. Set the organization Actions secret `OPENROUTER_KEY` so it is
available to repositories receiving the shared workflows. It does not use a
Qodo-hosted service or send GitHub tokens to OpenRouter.

On PR open, reopen, ready-for-review, and synchronize events, the workflow
posts or updates `/describe` and `/agentic_review` results. Pushing a new commit
runs the workflow again and updates the existing bot comments in place rather
than posting duplicates. Manual `/review` and automatic `/agentic_review`
share one review comment and one tracking state. On a PR comment, it supports:

| Command | Behavior |
| --- | --- |
| `/review` | Post or update the structured PR Reviewer Guide review |
| `/describe` | Post or update the structured PR description |
| `/agentic_review` | Same as `/review`; used by the automatic workflow |
| `/ask <question>` | Answer a question using the PR context |
| `/improve` | Post or update Qodo-style PR Code Suggestions; does not edit code |
| `/add_docs` | Generate a Sphinx-style file under `docs/` and commit it to the PR branch |
| `/update_changelog` | Add one entry to an existing Markdown changelog on the PR branch |

PR titles, descriptions, diffs, incremental diffs, and command arguments are
sent to OpenRouter to generate responses. Large diffs are capped per file and
overall so later changed files are not dropped from the review context.

## Review output

Manual `/review` and automatic `/agentic_review` comments use a Qodo-style
`PR Reviewer Guide 🔍` format: a concise summary and a table with the estimated
review effort, model-provided score, relevant-test and security notes, plus up
to ten severity-ordered focus areas tied to PR diff lines. Each focus area has
a severity icon, an optional category, its impact, and a suggested fix.
Medium-severity issues with realistic, concrete impact are included alongside
critical and high findings; purely speculative or stylistic comments are
omitted. When there are no actionable findings, the table shows
`No major issues detected`.

## Incremental updates and fixed tracking

Each review, suggestion, and description comment embeds a compressed state
marker (`<!-- openrouter-pr-assistant-state:... -->`) containing the current
head commit SHA and the open findings or suggestions. On a later commit:

- The assistant requests the compare diff between the previous and current
  head SHA and sends it with the previous open findings/suggestions to the
  model.
- Previous items are re-checked against the new code. An issue counts as fixed
  when the pushed change addresses its underlying problem, even if the
  implementation differs slightly from the suggestion or lands in another
  file.
- Resolved items move to a `Fixed since previous review` or `Fixed suggestions`
  section with the commit and brief evidence. Fixed tracking only resolves
  items when the head SHA changed.
- Unresolved previous items stay open. If the model silently drops a previous
  finding instead of marking it resolved, it remains in the open list.
- Up to 30 fixed items are retained per comment. If the incremental compare
  diff cannot be fetched, the model is told to inspect the current diff instead.

## Suggestion and description output

`/improve` renders a Qodo-style `PR Code Suggestions ✨` table with category,
suggestion details, an impact rating (High/Medium/Low from a 1–10 score),
rationale, line links, and a suggested diff when the model provides existing
and improved code.

`/describe` renders a structured `PR Description` with checked PR types, a
bullet summary, a `Changes Walkthrough` table of changed files, and a collapsible
copy of the original PR description.

All comment responses end with a compact command footer. Review, suggestion,
and description commands show a temporary `⏳` progress placeholder while the
model runs; if generation fails, the previous comment is restored (or a concise
failure notice replaces a new placeholder).

## Reliability

If the primary free model returns an empty response because it spent the whole
token budget on internal reasoning, the assistant retries with a
concise-response instruction, a larger output budget, and a capped reasoning
budget. If the primary model still fails or returns nothing, it tries the free
fallback models `z-ai/glm-5.3:free` and `google/gemma-4-31b-it:free`. Repositories
can override the fallback list with the `OPENROUTER_FALLBACK_MODELS` environment
variable (comma-separated model IDs); set it to `none` to disable fallbacks.
For JSON commands, the assistant also extracts a JSON object embedded in prose
and retries or falls back to another free model when the response is not a
usable JSON object. Findings or suggestions that reference lines outside the PR
diff are dropped when valid items remain; if a whole response fails validation,
the assistant retries once with the validation error. Reported line numbers are
anchored to the exact diff line text (`line_text`) when the model supplies it,
so links point at the intended line even if the model miscounted.

The write commands require a same-repository PR and a repository collaborator.
They use `BEARSAMPP_BOT_PAT` to commit changes so normal checks can run on the
updated PR branch. The assistant reads PR diffs through the GitHub API and never
checks out or executes PR code.
