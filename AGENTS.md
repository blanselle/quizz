# AGENTS.md

Quizz API: a Symfony 8.1 / PHP 8.4 API that turns photos of a school lesson (primary to
high school) into multiple-choice quizzes through an AI provider. Doctrine ORM on
PostgreSQL, API Platform 5 (JSON), JWT authentication (Lexik + refresh tokens). Check
`composer.json` and `symfony.lock` for what is installed; `readme.md` explains the setup.

## Architecture

`src/` is organised **by kind of class, never by feature**. A directory says what a class
*is*; do not create feature folders (`Quiz/`, `Ai/`...).

| Directory | Holds |
| --- | --- |
| `Client/` | calls to external APIs: the `StructuredOutputClient` interface, its adapters (`GeminiClient`) and the selector |
| `Command/` | console commands |
| `Controller/` | plain controllers (only the login and refresh routes) |
| `Doctrine/` | API Platform query extensions |
| `Dto/` | readonly data carried around, no behaviour. Sub-folders only here: `Ai/`, `Analysis/`, `Plan/`, `Writing/` |
| `Entity/`, `Repository/` | persistence; API resources are declared on the entities with attributes |
| `Enum/`, `Exception/` | enums and exceptions |
| `Service/` | all the logic: pipeline, stages, reviewers, image and prompt handling |
| `State/` | API Platform processors (custom write logic) |
| `Util/` | pure static helpers |

Rules:

- `Dto`, `Entity`, `Enum` and `Exception` are excluded from autowiring in `config/services.yaml`;
  keep it that way. Put behaviour in `Service/`, not in DTOs.
- Custom API operations go through a **state processor** on the resource, not a controller:
  API Platform 5 does not serialize what a custom controller returns.
- Everything specific to an AI provider (wire format, file upload, error codes) stays in
  `Client/`. The rest of the code depends only on `StructuredOutputClient` and neutral
  exceptions (`AiQuotaExceededException`, `AiContentBlockedException`...). To add a provider:
  implement the interface and tag it with `#[AsTaggedItem('name')]` and
  `#[Autoconfigure(tags: ['app.ai.provider'])]`, then set `AI_PROVIDER`.
- The generation is three sequential stages (`LessonAnalyzer`, `QuizPlanner`, `QuizWriter`)
  orchestrated by `QuizGenerationPipeline`, which must stay independent of HTTP (it will move to
  a Messenger worker). Each stage has its own model (`AI_MODEL_*`).
- Prompts and JSON schemas live in `prompts/` (`<stage>.system.md`, `<stage>.schema.json`), loaded
  by `PromptLibrary`. The language rules per school stage are `style.<stage>.md` (primary, middle, high),
  injected into the writer prompt through `{{style}}`. Their version is a hash of the content: changing a
  prompt needs no manual bump, but must keep `PromptLibraryTest` green.
- `gradeLevel` is **required** on `POST /api/quizzes` and orients the language of the questions
  (`GradeLevel` → `SchoolStage` enums, which also hold the length limits checked in `WrittenQuizReviewer`).
  The analysis stage must never receive it. Do not add a "detect the level from the photos" path.
- A model's output is never trusted: it is mapped to a DTO by `AiOutputMapper`, then checked
  **in code** by a reviewer (`PlanReviewer`, `WrittenQuizReviewer`, the checks of `LessonAnalyzer`).
  Rules the model keeps breaking belong in a reviewer, not only in the prompt.
- Every provider call is stored (`AiCall`: prompt, raw answer, tokens, duration, error). Photos are
  never stored locally and are deleted at the provider right after the analysis (`ProviderFile`).
- Tests mirror `src/` (`tests/Unit/Service/...`, `tests/Unit/Client/...`, `tests/Functional/...`);
  `tests/Support/` holds the fake provider and the fixtures.

## AI provider: hard rules

- **Never call the real provider (Google) from tests, scripts or manual checks.** No `curl`
  on the real API, no request to `POST /api/quizzes` with a real key, no command that triggers
  a generation. Functional tests use `FakeStructuredOutputClient`; the Gemini adapter is tested with
  `MockHttpClient`. Only the project owner runs real tries.
- Do not add a command or a Make target that triggers real calls.
- The API key lives in `.env.local` (git-ignored). Never print it, copy it into a committed file or a
  test, or send it anywhere.

## Persistence and tooling

- Schema changes: `bin/console doctrine:migrations:diff`, then review the migration. `maker-bundle` is
  deliberately not installed: write entities by hand.
- Run commands in the container (`docker compose exec php ...`) or through the Makefile
  (`make test-db`, `make test`, `make migrate`).
- Tests need the test database: `make test-db` once, then `make test`.
- `composer.json` sets `extra.symfony.allow-contrib: false` and `docker: false`: contrib recipes are
  ignored, which is why `GesdinetJWTRefreshTokenBundle` is registered by hand in
  `config/bundles.php`, and Flex must not add its own database service to `compose.yaml`.

## Adding features: Flex, not hand-wiring

Install new capabilities with `composer require <package>` (e.g. `symfony/lock`,
`symfony/messenger`, `orm-pack`) and let the Flex recipe register the bundle and
generate its config. Don't hand-edit `config/bundles.php` or hand-write a bundle's
base config; that's what the recipe is for. Don't skip a good-fit component just
because it isn't installed yet; installing it is one command.

## Conventions

Follow https://symfony.com/doc/current/best_practices.html to write idiomatic
Symfony:

- Use PHP attributes for framework metadata, and not only on controllers:
  `#[Route]`, `#[MapRequestPayload]`, `#[IsGranted]` on actions, `#[Assert\...]`
  on properties, `#[AsCommand]`, `#[AsEventListener]`, `#[AsMessageHandler]`, and
  `#[AsAlias]` / `#[AsTaggedItem]` / `#[Autoconfigure]` on services. No YAML or
  XML routing.
- Rely on autowiring and autoconfiguration. Type-hint constructor arguments and
  let the container resolve them. Where a type-hint can't express it, stay in the
  class with `#[Autowire]` (parameters, env vars, expressions) or `#[Target]` (one
  of several implementations of an interface). A YAML service definition is the
  last resort, not the first.
- Controllers extend `AbstractController`, stay thin, and delegate to services.
- Use the framework for what it already does: Form for server-rendered forms,
  Validator for validation, Serializer for JSON, Messenger for async work,
  Security (voters, authenticators) for access control, Twig `path()`/`url()`
  instead of hardcoded URLs.
- Before hand-writing infrastructure (locks, queues, caches, HTTP clients,
  mailers, schedulers) or reaching for a third-party library, check whether a
  Symfony component covers it. It usually does.

Three specifics worth spelling out, because they are easy to get wrong:

- Bind request data with `#[MapRequestPayload]` / `#[MapQueryString]` on action
  arguments, which wires up Serializer and Validator for you, instead of calling
  `json_decode()` or `SerializerInterface` by hand. If neither package is
  installed yet, `composer require` them rather than falling back to manual
  parsing.
- Use constructor property promotion, and `readonly` for DTOs and value objects.
- Use `symfony/lock` (`LockFactory`) for mutual exclusion. A hand-built flag or
  lock file looks fine in review and is usually wrong under concurrency.

## Everyday workflow

- Run the app with `symfony serve -d`, and commands with `symfony console ...`
  (or `bin/console` when the Symfony CLI isn't available).
- When something fails, read `var/log/dev.log` and the web profiler
  (`/_profiler`) before changing code.
- If `maker-bundle` is installed, prefer `bin/console make:*` with every argument
  passed up front and `--no-interaction` where supported: makers prompt on a
  terminal by default, which hangs a non-interactive shell. If a maker still
  needs interactive input, hand-write the code instead.
- If Doctrine ORM is installed, schema changes go through migrations
  (`bin/console make:migration`, then `doctrine:migrations:migrate`), never
  `doctrine:schema:update` or hand-written SQL.
- `.env` is committed and holds defaults only. Real secrets belong in `.env.local`
  (git-ignored) or the secrets vault (`bin/console secrets:set`), read via
  `%env(...)%`.

## Testing

Install `symfony/test-pack` if it isn't already. Functional/HTTP tests extend
`WebTestCase`; service-level tests extend `KernelTestCase`. Run
`php bin/phpunit` (falls back to `vendor/bin/phpunit`). A feature isn't done
until it has a test that exercises it the way a caller would, an HTTP request for
a controller or a service call for a service, not just "it didn't throw."

## Code style

Symfony's coding standard, the `@Symfony` php-cs-fixer ruleset (a PSR-12-derived
superset). Run `vendor/bin/php-cs-fixer fix` if `friendsofphp/php-cs-fixer` is
installed; it isn't part of the skeleton by default.

## Discover, don't guess

Framework APIs change between versions and your training data may be stale. Look
things up in the project instead of relying on memory:

- `bin/console about`: versions, environment, paths.
- `bin/console debug:router`, `debug:container`, `debug:autowiring <name>`,
  `debug:config <bundle>`, `config:dump-reference <bundle>`: what exists and how
  it is configured.
- `bin/console lint:container`, plus `lint:twig templates/` and
  `lint:yaml config/` where those packages are installed: validate before running.
- Read the installed source and docblocks under `vendor/`.
- Docs: https://symfony.com/doc/current/ (switch to the version matching
  `composer.json` if it differs).
