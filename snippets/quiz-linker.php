<?php
/**
 * LearnDash Safe Quiz Linker — Links quizzes to lessons in the course step hierarchy.
 *
 * Install as a WordPress Code Snippet (WPCode, Code Snippets plugin, etc.).
 * Creates REST endpoint: POST /wp-json/emprx/v1/set-steps-safe
 *
 * WHY THIS EXISTS:
 * After creating quizzes, they must be registered in the course's ld_course_steps
 * post meta. The LearnDash REST API steps endpoint is destructive — it replaces the
 * entire structure. This snippet safely reads, modifies, and writes back.
 *
 * CRITICAL: Uses LearnDash 4.21.1 schema format.
 *
 * SECURITY: Requires manage_options capability (admin only).
 * CLEANUP: Deactivate this snippet after all quizzes are linked.
 */

add_action('rest_api_init', function () {
    register_rest_route('emprx/v1', '/set-steps-safe', [
        'methods'  => 'POST',
        'callback' => function ($req) {
            $body = $req->get_json_params();
            $course_id = intval($body['course_id'] ?? 0);
            $lesson_quiz_map = $body['lesson_quiz_map'] ?? [];

            if (!$course_id || empty($lesson_quiz_map)) {
                return new WP_Error('missing', 'course_id and lesson_quiz_map required', ['status' => 400]);
            }

            $steps_data = get_post_meta($course_id, 'ld_course_steps', true);

            if (empty($steps_data) || !is_array($steps_data)) {
                return new WP_Error('no_steps', 'No existing ld_course_steps found', ['status' => 404]);
            }

            if (!isset($steps_data['steps']['h']['sfwd-lessons'])) {
                return new WP_Error('bad_structure', 'Course steps missing h > sfwd-lessons', ['status' => 500]);
            }

            $lessons = &$steps_data['steps']['h']['sfwd-lessons'];
            $linked = [];

            foreach ($lesson_quiz_map as $lesson_id => $quiz_id) {
                $lesson_id = intval($lesson_id);
                $quiz_id   = intval($quiz_id);

                if (!isset($lessons[$lesson_id])) {
                    $linked[] = [
                        'lesson_id' => $lesson_id,
                        'quiz_id'   => $quiz_id,
                        'status'    => 'skipped - lesson not found in steps',
                    ];
                    continue;
                }

                // Ensure lesson has the sub-item structure
                if (!is_array($lessons[$lesson_id]) || empty($lessons[$lesson_id])) {
                    $lessons[$lesson_id] = [
                        'sfwd-topic' => [],
                        'sfwd-quiz'  => [],
                    ];
                }

                if (!isset($lessons[$lesson_id]['sfwd-quiz'])) {
                    $lessons[$lesson_id]['sfwd-quiz'] = [];
                }
                if (!isset($lessons[$lesson_id]['sfwd-topic'])) {
                    $lessons[$lesson_id]['sfwd-topic'] = [];
                }

                // Add quiz under lesson
                $lessons[$lesson_id]['sfwd-quiz'][$quiz_id] = [];

                // Update quiz post meta
                $quiz_meta = get_post_meta($quiz_id, '_sfwd-quiz', true);
                if (is_array($quiz_meta)) {
                    $quiz_meta['sfwd-quiz_course'] = $course_id;
                    $quiz_meta['sfwd-quiz_lesson'] = $lesson_id;
                    update_post_meta($quiz_id, '_sfwd-quiz', $quiz_meta);
                }

                $linked[] = [
                    'lesson_id' => $lesson_id,
                    'quiz_id'   => $quiz_id,
                    'status'    => 'linked',
                ];
            }

            // Ensure version stays at 4.21.1
            $steps_data['version'] = '4.21.1';
            $steps_data['empty']   = false;

            update_post_meta($course_id, 'ld_course_steps', $steps_data);

            return [
                'success'    => true,
                'course_id'  => $course_id,
                'linked'     => $linked,
                'version'    => $steps_data['version'],
            ];
        },
        'permission_callback' => function () {
            return current_user_can('manage_options');
        },
    ]);
});
