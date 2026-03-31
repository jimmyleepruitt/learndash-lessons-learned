# What Breaks LearnDash 4.21.1

A catalog of things that will crash or break LearnDash, discovered through painful trial and error.

## Fatal Errors

### 1. stdClass Objects in Course Steps

**Error:** `Cannot use object of type stdClass as array in class-ldlms-model-course-steps.php:1714`

**Cause:** Writing `ld_course_steps` post meta with PHP `stdClass` objects anywhere in the data structure.

**Fix:** Always use `array()` instead of `new stdClass()` or `(object)[]`. Every value in the steps hierarchy must be a PHP array, never an object.

```php
// WRONG — will crash
'sfwd-lessons' => (object)[
    8728 => new stdClass(),
]

// CORRECT
'sfwd-lessons' => array(
    8728 => array(),
)
```

### 2. Wrong Version in Course Steps

**Error:** Course builder loads but shows corrupted structure, or lessons/quizzes disappear.

**Cause:** Writing `ld_course_steps` with `version => '5.0.4'` and extra keys (`t`, `r`, `l`, `co`, `legacy`, `sections`).

**Fix:** Use exactly `version => '4.21.1'` and only the `h` key inside `steps`. See [course-steps-schema.md](course-steps-schema.md).

## Silent Breakage (No Error, Just Broken)

### 3. LearnDash REST API v2 for Quiz Questions

**Symptom:** Questions appear in WP Admin list but have no answer options. Quiz renders empty.

**Cause:** `POST /wp-json/ldlms/v2/sfwd-question` creates WP posts but does NOT write to ProQuiz tables (`wp_learndash_pro_quiz_question.answer_data`).

**Fix:** Use LearnDash internal PHP classes via a custom endpoint. See [quiz-creator.php](../snippets/quiz-creator.php).

### 4. Page Optimize Plugin (Automattic)

**Symptom:** "Start Quiz" button does nothing. No JavaScript errors in console.

**Cause:** Page Optimize concatenates and minifies `wpProQuiz_front.js` with other scripts, breaking quiz initialization.

**Fix:** Deactivate Page Optimize entirely. Do NOT reactivate.

### 5. Missing ld_quiz_questions Meta

**Symptom:** Quiz loads but shows "0 questions" or renders empty.

**Cause:** The `ld_quiz_questions` post meta on the quiz post was not set. This meta maps WP question post IDs to ProQuiz question IDs.

**Fix:** After creating questions, update the quiz post meta:

```php
$question_map = [];
foreach ($created_questions as $q) {
    $question_map[$q['post_id']] = $q['pro_id'];
}
update_post_meta($quiz_post_id, 'ld_quiz_questions', $question_map);
```

### 6. Course Steps POST Endpoint is Destructive

**Symptom:** Existing lessons/quizzes disappear from course after updating steps.

**Cause:** `POST /wp-json/ldlms/v2/sfwd-courses/{id}/steps` **replaces** the entire structure rather than merging.

**Fix:** Always read existing steps first, modify, then write back. Use `get_post_meta()` / `update_post_meta()` directly.

## Prevention Checklist

- [ ] Page Optimize plugin is deactivated
- [ ] Quiz questions created via internal PHP classes, not REST API v2
- [ ] Course steps use version `4.21.1` with only the `h` key
- [ ] All values in steps hierarchy are arrays, not objects
- [ ] `ld_quiz_questions` meta is set on each quiz post
- [ ] Steps are read-modify-write, never blind overwrite
- [ ] Rewrite rules flushed after adding new quiz posts
