# LearnDash Quiz Creation & Linking Workflow

Complete 3-step process for creating quizzes with working answers and linking them to lessons without breaking LearnDash.

## Prerequisites

- WordPress with LearnDash 4.21.1 installed
- WP Code Snippets plugin (or similar PHP snippet manager)
- A WordPress user with `manage_options` capability
- WP Application Password for API authentication

## Step 1: Create Quiz with Questions

**Endpoint:** `POST /wp-json/testquiz/v1/create`
**Snippet:** [`quiz-creator.php`](../snippets/quiz-creator.php)

This snippet uses LearnDash's internal PHP classes to create quizzes properly:

- `WpProQuiz_Model_QuizMapper::save()` — creates ProQuiz quiz entry
- `WpProQuiz_Model_QuestionMapper::save()` — creates questions with serialized `answer_data`
- `WpProQuiz_Model_AnswerTypes` — builds answer objects with `setAnswer()`, `setCorrect()`, `setPoints()`
- `wp_insert_post()` + `update_post_meta()` — creates WP post layer

### Payload

```json
{
  "course_id": 8507,
  "lesson_id": 8728,
  "quiz_title": "Module 1: Knowledge Check",
  "questions": [
    {
      "title": "Short identifier title",
      "question": "<p>Full HTML question stem</p>",
      "answers": [
        {"answer": "Option A", "correct": false},
        {"answer": "Option B (right answer)", "correct": true},
        {"answer": "Option C", "correct": false},
        {"answer": "Option D", "correct": false}
      ],
      "correct_msg": "<p>Correct! Explanation here.</p>",
      "incorrect_msg": "<p>Incorrect. Explanation here.</p>"
    }
  ]
}
```

### Example cURL

```bash
curl -s -u 'user@example.com:XXXX XXXX XXXX XXXX XXXX XXXX' \
  -X POST 'https://yoursite.com/wp-json/testquiz/v1/create' \
  -H 'Content-Type: application/json' \
  -d @quiz-payload.json
```

### Response

```json
{
  "success": true,
  "quiz_post_id": 9078,
  "quiz_pro_id": 301,
  "questions_created": [
    {"post_id": 9079, "pro_id": 302, "title": "Q1 title"},
    {"post_id": 9080, "pro_id": 303, "title": "Q2 title"}
  ],
  "edit_url": "https://yoursite.com/wp-admin/post.php?post=9078&action=edit"
}
```

## Step 2: Link Quiz to Lesson in Course Steps

**Endpoint:** `POST /wp-json/emprx/v1/set-steps-safe`
**Snippet:** [`quiz-linker.php`](../snippets/quiz-linker.php)

After creating quizzes, they must be linked into the course builder's step hierarchy. This snippet reads the existing `ld_course_steps` post meta, adds quiz entries under specified lessons, and updates quiz meta with course/lesson associations.

### Payload

```json
{
  "course_id": 8507,
  "lesson_quiz_map": {
    "8728": 9078,
    "8729": 9083
  }
}
```

Where keys are lesson IDs and values are quiz post IDs.

### What the snippet does

1. Reads existing `ld_course_steps` from the course post meta
2. For each lesson→quiz pair, adds the quiz under the lesson's `sfwd-quiz` array
3. Updates each quiz's `_sfwd-quiz` meta with `sfwd-quiz_course` and `sfwd-quiz_lesson`
4. Writes the updated steps back to post meta
5. Preserves the exact LearnDash 4.21.1 schema format

## Step 3: Verify

1. **WP Admin**: Open the course edit page — it should load without fatal errors
2. **Frontend**: Check quiz URL resolves: `/courses/{slug}/lessons/{slug}/quizzes/{slug}/`
3. **404s**: If quiz URLs 404, flush rewrite rules (Settings → Permalinks → Save)
4. **Quiz function**: Click "Start Quiz" — answer options should display and scoring should work

## Batch Automation

For creating multiple quizzes, use the [Python automation script](../scripts/rebuild_quizzes.py).

## Troubleshooting

| Symptom | Cause | Fix |
|---------|-------|-----|
| "Start Quiz" button doesn't work | Page Optimize plugin active | Deactivate Page Optimize |
| Quiz shows but no answer options | Created via REST API v2 | Delete and recreate with snippet |
| Course builder crashes with stdClass error | Steps written with `stdClass` objects | Rewrite steps using only arrays |
| Course builder shows wrong structure | Steps written with version `5.0.4` | Rewrite steps with version `4.21.1` |
| Quiz 404 on frontend | Rewrite rules stale | Settings → Permalinks → Save |
| Questions don't appear in quiz | Missing `ld_quiz_questions` meta | Ensure quiz creator sets the mapping |
