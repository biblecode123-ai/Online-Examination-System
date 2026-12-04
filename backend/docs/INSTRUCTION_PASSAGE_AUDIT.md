# Universal Instruction + Passage Audit — Phase 1 Evidence

Cross-repository audit of Instructions and Passages across `ofijan-backend`,
`ofijan-cms`, `ofijan-new-front`. No code was modified during this audit.
Every finding cites an actual file/line verified on disk.

---

## 1. The existing data model (verdict: sound, no new schema needed)

| Table | Migration | Shape |
|---|---|---|
| `instructions` | `2026_06_06_04_093000_create_instructions_table.php` | `id, content, type(enum: global,exam,passage,group,question), context_type, context_id (polymorphic index), order_index, is_active` |
| `passages` | `2026_06_06_04_000002_create_passages_table.php` | `id, title(nullable), content(longText)` |
| `questions.passage_id` | same migration | FK → passages, `onDelete set null` |
| `question_groups` | `2026_06_06_04_093100_create_question_groups_table.php` | group/section entity |
| `questions.instruction` | added `2026_06_05_08_091150`, then **dropped** by `2026_06_06_04_000006_remove_instruction_columns.php` (which also dropped `exams.instruction`) | replaced by the polymorphic `instructions` table |

**Instruction contexts already modeled** (morphMany on each host):
- `app/Models/Exam.php:311-315` → `instructions()`
- `app/Models/Question.php:173-177` → `instructions()`
- `app/Models/Passage.php` → `instructions()`
- `app/Models/QuestionGroup.php:40-44` → `instructions()`
- `app/Models/Instruction.php` → polymorphic `context()`

This satisfies the universal principle (§3): instructions can attach to Exam,
Group, Passage, or Question with **zero schema changes**. Ordering within a
context = `order_index`; exam-wide question order = existing
`exam_questions.order_number` pivot (§21 satisfied — no second ordering field).

**Passage → Questions** already exists (`Passage::questions()` hasMany
`Question.passage_id`). Questions keep all their own metadata (§20).

## 2. Data counts (measured, not invented)

| Metric | Dev DB (`ofijan`) | Production (via API) |
|---|---|---|
| Passages | 0 | 119 rows |
| Distinct passage titles | — | 11 (10 titles used by >1 row; "Aristotle on Happiness" ×12) |
| Instructions | 0 | not publicly enumerable (admin API, auth-gated) |
| Questions linked to passages | 0 | ≥5 on passage 115 alone (`/api/passages/115/questions` returns real derived questions) |

The 119-rows/11-titles production pattern indicates **deliberate per-question
duplication of shared passages** (same title, many rows). Per §16 this is NOT
auto-merged — it needs a content-identical check + admin decision. Flagged as
`CONTENT REVIEW REQUIRED` / Phase 6 candidate.

## 3. Findings

### F1 — Authed v1 questions endpoint omits passage AND instructions
- Repository: ofijan-backend
- File: `app/Http/Controllers/ExamController.php`
- Lines: 886-894 (`->with([...])` — no `passage`, no `instructions`) and the
  `$mapped` payload 908-943 (no `passage`, no `merged_instructions` keys)
- Current: only the legacy mirror exposes passage content (line 335-339 of
  PublicExamController) and only QuestionResource exposes instructions.
- Problem: every authed exam mode (test/study/gaming/real) consumes this
  endpoint (`routes/api/v1/exam.php:40`); students never receive instructions
  or passage content there.
- Impact: the single spec-critical gap. Passage-based and instruction-bearing
  exams render without context for logged-in students.
- Fix: eager-load `'questions.passage.instructions'` and
  `'questions.instructions'`; include `passage` (id/title/content) and
  `instructions` (content/type/order, active only) in the payload. Answer-key
  protection unchanged (options never include `is_correct` for students).

### F2 — Public mirror omits passage instructions + exam instructions
- Repository: ofijan-backend
- File: `app/Http/Controllers/Api/V1/Exam/PublicExamController.php`
- Lines: 295 (`with(['options','topic','passage'])` — no instruction load),
  335-339 (passage emitted without its instructions), and both branches of the
  response builders (limited 320-355 and full 380-410) never include exam- or
  question-level instructions.
- Problem: guest flow (and the frontend fallback path) has partial support.
- Fix: eager-load `'passage.instructions'` and `'instructions'`; emit
  `instructions` arrays alongside the passage block. `revealAnswerKey`
  semantics untouched.

### F3 — Frontend mapper reads phantom fields
- Repository: ofijan-new-front
- File: `src/shared/lib/apiClient.ts`
- Lines: 495-510 (studentAPI.getExamQuestions mapping)
- Current: maps `q.question_instruction` (sent by NO endpoint) and
  `q.context` (sent by NO endpoint); drops `q.passage` when present.
- Impact: even where the backend does send instructions/passage, the SPA
  discards them; passage-based exams render bare questions.
- Fix: map `merged_instructions`/`instructions` arrays and the `passage`
  object into the normalized question shape.

### F4 — Renderer has no instruction/passage UI
- Repository: ofijan-new-front
- File: `src/apps/exams/pages/ExamModeHandler.tsx`
- Lines: 12-23 (`Question` interface lacks fields), 283-345
  (`renderQuestion` renders text + options only)
- Impact: no instruction banner, no passage panel, no dedupe of shared
  passages across consecutive questions (§24/§25).
- Fix: extend the interface; render instruction block (per-question +
  passage-scoped) and a sticky passage panel rendered once per passage id;
  render exam-level instructions on the existing instructions screen
  (229-275) from real exam data.

### F5 — Two parallel PassageControllers (drift risk)
- Repository: ofijan-backend
- File: `app/Http/Controllers/PassageController.php` vs
  `app/Http/Controllers/Api/V1/Question/PassageController.php` (112 diff
  lines: response envelopes differ — resource collection vs
  paginatedResponse, listAll returns content vs id/title only)
- Impact: CMS (`passageApi`) consumes legacy; v1 routes consume the other.
  Duplicated logic, inconsistent serialization (§22/§32).
- Fix: keep both routes (clients depend on them) but note the divergence;
  a consolidation is a standalone refactor, not required for the spec.

### F6 — Public passage endpoint exposes full content unpaginated
- Repository: ofijan-backend
- File: `routes/api/legacy.php:171` (`GET /passages` public)
- Current: full `content` for all rows, no pagination (prod: 119 rows).
- Impact: payload weight; acceptable security-wise (content is student-visible
  material) but wasteful (§32). v1 equivalent is auth-gated for staff.
- Fix (deferred): paginate or trim to id/title unless `?with_content=1`.

### F7 — CMS already has universal-instruction UI
- Repository: ofijan-cms
- File: `src/components/admin/InstructionManager.tsx` (contextType:
  global/exam/passage/group/question) — wired into
  `EnhancedQuestionEditor.tsx:710-721` (exam/passage/group/question tabs) and
  `QuestionEditor.tsx:1166-1193`
- Verdict: CMS supports all contexts **except** a dedicated exam-level
  instruction field in the exam editor itself (exam instructions are only
  authorable from inside a question's editor context). Passage-first workflow
  (§12) partially exists: passages are selectable/creatable from the question
  editor; no standalone `/admin/passages` page.
- Fix: add exam-instruction authoring to the exam editor and a passages
  management page (Phase 4, after backend phases land).

## 4. Security re-check (§26)
- `getWithQuestions` maps options WITHOUT `is_correct` unless
  admin/teacher (ExamController.php:917-927) — holds after fix.
- PublicExamController strips explanation/answer for non-study and gates
  `is_correct` behind `$revealAnswerKey && mode=study` (PublicExamController.php:346-350).
- Instructions and passage content are student-visible by design — including
  them introduces no answer-key exposure.

## 5. Implementation order (phases 3-5 of this task)
1. Backend F1 + F2 (payload completeness; both endpoints; tests pin them).
2. Frontend F3 + F4 (mapper + renderer).
3. CMS F7 polish (exam-editor instruction field; passages page).
