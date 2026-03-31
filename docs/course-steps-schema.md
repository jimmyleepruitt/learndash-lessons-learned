# LearnDash 4.21.1 Course Steps Schema

The `ld_course_steps` post meta controls the course builder's hierarchy. Getting this wrong will crash the course builder or silently corrupt the course structure.

## Correct Schema

```php
array(
  'steps' => array(
    'h' => array(                          // ONLY 'h' key — no t/r/l/co/legacy/sections
      'sfwd-lessons' => array(
        8728 => array(                     // lesson WITH quiz and/or topics
          'sfwd-topic' => array(),         // topics under this lesson (empty if none)
          'sfwd-quiz' => array(
            9078 => array(),               // quiz_post_id => empty array
          ),
        ),
        8729 => array(                     // lesson WITHOUT sub-items = empty array
          'sfwd-topic' => array(),
          'sfwd-quiz' => array(
            9083 => array(),
          ),
        ),
        8730 => array(),                   // lesson with no topics or quizzes
      ),
      'sfwd-quiz' => array(),             // course-level quizzes (usually empty)
    ),
  ),
  'course_id' => 8507,
  'version' => '4.21.1',                  // MUST be 4.21.1
  'empty' => false,
  'course_builder_enabled' => true,
  'course_shared_steps_enabled' => true,
  'steps_count' => 6,                     // total lesson count only
)
```

## Key Rules

### 1. Only use the `h` key inside `steps`

The `h` key stands for "hierarchy." Do NOT include any of these extra keys:
- `t` (tree)
- `r` (reverse)
- `l` (list)
- `co` (course outline)
- `legacy`
- `sections`

These are used by LearnDash 5.x or computed internally. Writing them with 4.21.1 causes parsing failures.

### 2. Version must be `4.21.1`

```php
'version' => '4.21.1',  // correct
'version' => '5.0.4',   // WRONG — will break
```

### 3. All values must be PHP arrays

Every value in the hierarchy must be a PHP array. Never use:
- `new stdClass()`
- `(object)[]`
- JSON-decoded objects (use `json_decode($json, true)` with the `true` flag)

### 4. Empty lessons = empty array

A lesson with no topics or quizzes should be an empty array:

```php
8730 => array(),  // correct
8730 => null,     // WRONG
```

### 5. Lesson with sub-items needs explicit keys

If a lesson has ANY sub-items, include both keys even if one is empty:

```php
8728 => array(
  'sfwd-topic' => array(),     // required even if no topics
  'sfwd-quiz' => array(
    9078 => array(),
  ),
),
```

### 6. steps_count = number of lessons

The `steps_count` field counts only top-level lessons, not topics or quizzes.

## Reading and Writing Steps

```php
// Always read before writing
$steps = get_post_meta($course_id, 'ld_course_steps', true);

// Modify $steps...

// Write back
update_post_meta($course_id, 'ld_course_steps', $steps);
```

Never use the LearnDash REST API steps endpoint — it replaces the entire structure and may corrupt the format.
