# Eneba internship project

Read IMPLEMENTATION_PLAN.md, README.md, the relevant routes, callers, tests and CI before edits. Preserve unrelated work, including untracked files. Follow the user's current scope and explain decisions in plain English. For independent tasks assign separate file ownership and a verification agent. The coordinating agent integrates changes, runs checks and appends the full prompts, replies and agent exchanges to AI_CONVERSATION.md. Keep the transcript private for separate submission.

## Requirements

- The assignment specifies React and PHP or Go. This project uses PHP 8.4, Laravel 13, REST, PostgreSQL 17, React 19, TypeScript, React Router, Vite, Tailwind and Node 24. Follow the lockfiles and .editorconfig. Keep one same-origin application.
- Match Eneba on desktop and mobile, English and EUR. Keep the demo clearly labeled. Store monetary amounts as integer cents. Serve homepage blocks from independent backend queries or data sources. Keep merchandising content out of React. Use local, credited assets.
- Support catalog filters, sorting, global partial and typo-tolerant search, product details and seller comparison. Preserve the chosen offer. Use Sanctum sessions and CSRF protection for authentication. Protect checkout and order history, enforce ownership and simulate payments only. Issue unique demo keys transactionally. Never collect actual payment details.
- Use reversible migrations and repeatable seeds. Preserve purchases and assigned stock. Use parameterized queries, avoid per-product reads and explicitly select public fields. Never expose unassigned keys, credentials or private user data.

## Verification and delivery

- Use the local PHP and PostgreSQL paths in README.md. Only use loopback eneba_test for automated database tests. Never reset a shared database. Coordinate database writes with the lead. Check rollback on disposable storage.
- Start with focused Pest and browser tests. Run php artisan test, php vendor/bin/pint --test, npm run typecheck, npm run lint, npm run test:unit, npm run build and npm run test:e2e. Check affected screens at 320, 390, 768, 1024 and 1440 px. Document failures, unverified checks and schema recovery.
- Keep .env, .local, credentials, CV and private logs out of Git and Docker. Required submission items include accessible GitHub source, a public free-tier deployment and complete AI conversation history. The registration reply also needs the applicant's name and English CV. Publishing and sending require authorization.
