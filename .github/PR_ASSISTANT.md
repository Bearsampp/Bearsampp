# OpenRouter PR Assistant

The shared PR assistant uses OpenRouter's `openrouter/free` model. Set the
organization Actions secret `OPENROUTER_KEY` so it is available to repositories
receiving the shared workflows. It does not use a Qodo-hosted service or send
GitHub tokens to OpenRouter.

On PR open, reopen, ready-for-review, and synchronize events, it posts or
updates `/describe` and `/agentic_review` results. On a PR comment, it supports:

| Command | Behavior |
| --- | --- |
| `/review` | Post a structured review summary with severity, changed-file line references, impact, and suggested fixes |
| `/ask <question>` | Answer a question using the PR context |
| `/improve` | Comment with suggested improvements; does not edit code |
| `/add_docs` | Generate a Sphinx-style file under `docs/` and commit it to the PR branch |
| `/update_changelog` | Add one entry to an existing Markdown changelog on the PR branch |

PR titles, descriptions, diffs, and command arguments are sent to OpenRouter to
generate responses.

Manual `/review` and automatic `/agentic_review` comments use a Qodo-style
`PR Reviewer Guide 🔍` format: a concise summary and a table with the estimated
review effort, relevant-test and security notes, plus up to ten severity-ordered
focus areas tied to PR diff lines, each with its impact and suggested fix. When
there are no actionable findings, the table shows `No major issues detected`.

If the free OpenRouter model returns an empty response because it spent the whole
token budget on internal reasoning, the assistant retries with a concise-response
instruction, a larger output budget, and a capped reasoning budget.

The write commands require a same-repository PR and a repository collaborator.
They use `BEARSAMPP_BOT_PAT` to commit changes so normal checks can run on the
updated PR branch. The assistant reads PR diffs through the GitHub API and never
checks out or executes PR code.
