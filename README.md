# LearnDash Quiz & Lesson Automation — Lessons Learned

Hard-won knowledge from building 18 quizzes across 3 LearnDash courses on WordPress (LearnDash 4.21.1) for the EMPoweRx Pre-Conference Workshops.

## The Problem

LearnDash's REST API v2 is **broken for quiz question creation**. The endpoint `ldlms/v2/sfwd-question` (POST) creates WordPress posts but **does NOT write to the ProQuiz database tables** (`wp_learndash_pro_quiz_question.answer_data`). This means:

- Questions appear in WP Admin but have **no answer options**
- The "Start Quiz" button renders an empty quiz
- This is a known limitation documented by APlus Plugins

## The Solution

Use LearnDash's **internal PHP classes** directly via a custom REST endpoint (WordPress Code Snippet). This writes to both the WordPress post layer AND the ProQuiz tables correctly.

### Architecture

```
┌─────────────────────────────────────────────┐
│         LearnDash Quiz System                │
│                                              │
│  WordPress Layer          ProQuiz Layer      │
│  ┌──────────────┐    ┌──────────────────┐   │
│  │ sfwd-quiz    │    │ wp_learndash_    │   │
│  │ sfwd-question│    │ pro_quiz_master  │   │
│  │ (WP posts)   │    │ pro_quiz_question│   │
│  └──────┬───────┘    └────────┬─────────┘   │
│         │                     │              │
│         │    BOTH required    │              │
│         │    for working      │              │
│         │    quizzes          │              │
│         └─────────┬───────────┘              │
│                   │                          │
│         LD REST API v2                       │
│         only writes LEFT side ✗              │
│                                              │
│         Snippet (internal classes)           │
│         writes BOTH sides ✓                  │
└─────────────────────────────────────────────┘
```

## Quick Start

1. Install the [quiz creator snippet](snippets/quiz-creator.php) as a WordPress Code Snippet
2. Install the [quiz linker snippet](snippets/quiz-linker.php) as a WordPress Code Snippet
3. Use the [Python automation script](scripts/rebuild_quizzes.py) to batch-create quizzes
4. See the [workflow guide](docs/workflow.md) for the full 3-step process

## Key Files

| File | Purpose |
|------|---------|
| [`docs/workflow.md`](docs/workflow.md) | Complete 3-step quiz creation & linking workflow |
| [`docs/what-breaks-learndash.md`](docs/what-breaks-learndash.md) | Things that will crash LearnDash 4.21.1 |
| [`docs/course-steps-schema.md`](docs/course-steps-schema.md) | The exact `ld_course_steps` meta format |
| [`snippets/quiz-creator.php`](snippets/quiz-creator.php) | REST endpoint for creating quizzes with working answers |
| [`snippets/quiz-linker.php`](snippets/quiz-linker.php) | REST endpoint for linking quizzes to lessons safely |
| [`scripts/rebuild_quizzes.py`](scripts/rebuild_quizzes.py) | Python script for batch quiz creation |

## Gotchas

1. **Page Optimize plugin** (Automattic) concatenates `wpProQuiz_front.js` and breaks the Start Quiz button site-wide. Must stay deactivated.

2. **`ld_course_steps` version must be `4.21.1`**, not `5.0.4`. Writing with the wrong version and extra keys (`t`, `r`, `l`, `co`, `legacy`, `sections`) will crash the course builder.

3. **Never use `stdClass` objects** in course steps data. Must be all PHP arrays. `new stdClass()` anywhere in the steps causes: `Cannot use object of type stdClass as array in class-ldlms-model-course-steps.php:1714`

4. **Quiz creation requires BOTH database layers** — the WP post (`sfwd-quiz`, `sfwd-question`) AND the ProQuiz tables. Missing either one results in broken quizzes.

5. **The `ld_quiz_questions` post meta** maps WP question post IDs to ProQuiz question IDs. Missing this mapping means questions won't load in the quiz.

## Tested With

- WordPress 6.x
- LearnDash 4.21.1
- PHP 8.x
- WP Code Snippets plugin

## License

MIT
