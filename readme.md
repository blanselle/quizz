## Dependancies

- docker
- docker compose
- make

## Use

```shell
make install
```

You now car run https://project.app.local


To change project.app.local to whatever.app.local, change nginx network alias in compose.yaml

## Database

PostgreSQL runs in the `db` service. After the first `make up`:

```shell
make db-create
make migrate
```

## Authentication (JWT)

```shell
make jwt-keys   # generates config/jwt/*.pem (git-ignored)
```

| Endpoint | Description |
| --- | --- |
| `POST /api/users` | Public registration (`email`, `plainPassword` ≥ 12 chars) |
| `POST /auth/login` | `{"email", "password"}` → `{"token", "refresh_token"}` |
| `POST /auth/refresh` | `{"refresh_token"}` → new `token` and `refresh_token` (single use) |
| `/api/*` | Requires `Authorization: Bearer <token>` |

The JWT lasts 15 minutes, the refresh token 30 days.
In production, override `JWT_PASSPHRASE` (and `APP_SECRET`) with real secrets: the values in `.env` are for development only.

## Code layout

`src/` is organised by kind of class, not by feature:

| Directory | Holds |
| --- | --- |
| `Client/` | calls to external APIs: `StructuredOutputClient` (the provider interface), `GeminiClient`, the provider selector |
| `Command/` | console commands |
| `Controller/` | plain controllers (login and refresh routes) |
| `Doctrine/` | API Platform query extensions |
| `Dto/` | data carried between stages, without behaviour: `Ai/` (provider requests and responses), `Analysis/`, `Plan/`, `Writing/` |
| `Entity/`, `Repository/` | persistence |
| `Enum/`, `Exception/` | enums and exceptions |
| `Service/` | the logic: the pipeline, the three stages, their reviewers, image and prompt handling |
| `State/` | API Platform processors |
| `Util/` | pure helpers |

`prompts/` (system prompts and JSON schemas) sits at the root. `tests/` mirrors `src/`; `tests/Support/` holds the fake provider and the fixtures.

## Quiz generation (AI)

`POST /api/quizzes` (multipart) takes two fields and returns a quiz made of multiple-choice questions:

| Field | Required | Description |
| --- | --- | --- |
| `photos[]` | yes | 1 to 10 JPEG/PNG/WebP photos of a lesson, 10 MB each |
| `gradeLevel` | yes | school year of the lesson: `cp`, `ce1`, `ce2`, `cm1`, `cm2`, `6e`, `5e`, `4e`, `3e`, `2nde`, `1ere`, `terminale` (case and spellings like `6ème` or `1ère` are tolerated) |

A missing or unknown `gradeLevel` is a `422`, answered before anything is uploaded or counted in the hourly limit.
`GET /api/quizzes` and `GET /api/quizzes/{id}` return the quizzes of the authenticated user only (each one carries its `gradeLevel`).
The documentation is available at `/api/docs`.

The level sets the **language of the questions**: the plan and the writer are told who they write for, and the writer gets the
language rules of the school stage (`prompts/style.primary.md`, `style.middle.md`, `style.high.md`): short sentences, everyday words,
one idea per question, a list of adult-sounding words to avoid, `tu` in the explanations for primary and middle school. The analysis
stage never sees the level, so that reading the photos is not influenced by it.

The generation is a pipeline of three stages, each with its own prompt (`prompts/`), JSON schema, validation and model:

| Stage | Input | What it does | Model variable |
| --- | --- | --- | --- |
| 1. analysis | the photos | extracts concepts, tables and graphs, tells the lesson apart from what the student wrote | `AI_MODEL_ANALYZE` |
| 2. plan | the analysis | decides what the quiz evaluates (at most `app.quiz.max_questions` questions) | `AI_MODEL_PLAN` |
| 3. write | analysis + plan | writes one question per planned item (4 answers, explanation) | `AI_MODEL_WRITE` |

What the code checks by itself, because the models do not reliably do it: ids, quotes of the plan that must exist in the analysis,
pages that yielded nothing, tables whose columns do not add up, answers pointing to a document the student does not have (in the
question or in the explanation), duplicate answers, and the language limits of the school stage (length of the questions and of
the answers, adult-sounding words, two questions in one). A faulty answer is sent back to the model once with the reasons; if that
fails, an unusable question is dropped and a merely heavy one is kept.
The answers are shuffled by the server.

Setup:

```shell
# .env.local is git-ignored: the key never goes in a committed file
echo 'GEMINI_API_KEY=...' >> .env.local
make migrate
```

- **Providers**: the application only knows `App\Client\StructuredOutputClient`. Gemini is the first adapter (`AI_PROVIDER=gemini`).
  To add one (Claude, OpenAI...), implement the interface, tag the class with `#[AsTaggedItem('name')]` and
  `#[Autoconfigure(tags: ['app.ai.provider'])]`, then set `AI_PROVIDER`.
- **Photos**: they are resized, turned upright and re-encoded (EXIF dropped) before leaving the server, are never stored here, and are
  deleted at the provider as soon as the analysis is over. A failed deletion is recorded and retried by `make ai-purge`
  (schedule it, for example every 15 minutes).
- **Everything is stored**: `quiz_generation` (analysis, plan, warnings), `ai_call` (prompt, raw answer, tokens, duration, error,
  prompt version) and `provider_file`, so that a bad quiz can be traced back to the call that produced it.
- **Free tier**: Google may use the content sent through the free tier to improve its products. Do not send photos with names or
  faces of children, and use a paid project before opening the application to real users.
- **Duration**: the request is synchronous and takes about 1 to 3 minutes with `gemini-3.6-flash` (the analysis is the slow part).
  Running the pipeline in a Messenger worker is the planned next step: `QuizGenerationPipeline` does not depend on HTTP.
- **Limits**: 10 generations per hour and per user.

## Tests

```shell
make test-db
make test
```

The AI provider is replaced by a fake in the `test` environment: tests never reach the network or use the API key.
