<?php
/**
 * LearnDash Quiz Creator — Uses internal PHP classes to create quizzes with working answers.
 *
 * Install as a WordPress Code Snippet (WPCode, Code Snippets plugin, etc.).
 * Creates REST endpoint: POST /wp-json/testquiz/v1/create
 *
 * WHY THIS EXISTS:
 * LearnDash REST API v2 (ldlms/v2/sfwd-question POST) creates WP posts but does NOT
 * write to the ProQuiz tables (wp_learndash_pro_quiz_question.answer_data). This means
 * questions created via the API have no answer options. This snippet uses LD's own
 * internal classes to write BOTH the WP post layer AND the ProQuiz tables.
 *
 * SECURITY: Requires manage_options capability (admin only).
 * CLEANUP: Deactivate this snippet after all quizzes are created.
 */

add_action('rest_api_init', function () {
    register_rest_route('testquiz/v1', '/create', [
        'methods'  => 'POST',
        'callback' => function ($req) {
            $body      = $req->get_json_params();
            $course_id = intval($body['course_id'] ?? 0);
            $lesson_id = intval($body['lesson_id'] ?? 0);
            $quiz_title = sanitize_text_field($body['quiz_title'] ?? 'Test Quiz');
            $questions  = $body['questions'] ?? [];

            if (!$course_id || empty($questions)) {
                return new WP_Error('missing', 'course_id and questions required', ['status' => 400]);
            }

            // Step 1: Create the WPProQuiz master quiz entry
            $quizMapper = new WpProQuiz_Model_QuizMapper();
            $quizModel  = new WpProQuiz_Model_Quiz();
            $quizModel->setName($quiz_title);
            $quizModel->setBtnRestartQuizHidden(true);
            $quizModel->setShowPoints(false);
            $quizModel->setResultGradeEnabled(false);
            $quizModel->setQuizRunOnce(false);
            $savedQuiz  = $quizMapper->save($quizModel);
            $quiz_pro_id = $savedQuiz->getId();

            if (!$quiz_pro_id) {
                return new WP_Error('proquiz_fail', 'Failed to create ProQuiz entry', ['status' => 500]);
            }

            // Step 2: Create the WP quiz post (sfwd-quiz)
            $quiz_post_id = wp_insert_post([
                'post_title'  => $quiz_title,
                'post_type'   => 'sfwd-quiz',
                'post_status' => 'publish',
                'post_author' => get_current_user_id(),
            ]);

            // Step 3: Link quiz post to ProQuiz and course/lesson
            update_post_meta($quiz_post_id, '_sfwd-quiz', [
                'sfwd-quiz_quiz_pro'           => $quiz_pro_id,
                'sfwd-quiz_course'             => $course_id,
                'sfwd-quiz_lesson'             => $lesson_id,
                'sfwd-quiz_passingpercentage'  => '70',
                'sfwd-quiz_repeats'            => '',
            ]);

            // Step 4: Create questions
            $questionMapper   = new WpProQuiz_Model_QuestionMapper();
            $created_questions = [];
            $sort = 0;

            foreach ($questions as $q) {
                $sort++;

                // Build answer objects using LD's own class
                $answerData = [];
                foreach (($q['answers'] ?? []) as $a) {
                    $ans = new WpProQuiz_Model_AnswerTypes();
                    $ans->setAnswer($a['answer'] ?? '');
                    $ans->setCorrect(!empty($a['correct']));
                    $ans->setPoints(!empty($a['correct']) ? 1 : 0);
                    $ans->setHtml(false);
                    $ans->setSortString('');
                    $ans->setSortStringHtml(false);
                    $answerData[] = $ans;
                }

                // Create ProQuiz question model
                $questionModel = new WpProQuiz_Model_Question();
                $questionModel->setQuizId($quiz_pro_id);
                $questionModel->setTitle($q['title'] ?? 'Question');
                $questionModel->setQuestion($q['question'] ?? '');
                $questionModel->setAnswerType('single');
                $questionModel->setAnswerData($answerData);
                $questionModel->setCorrectMsg($q['correct_msg'] ?? '');
                $questionModel->setIncorrectMsg($q['incorrect_msg'] ?? '');
                $questionModel->setPoints(1);
                $questionModel->setSort($sort);
                $questionModel->setCorrectSameText(false);
                $questionModel->setTipEnabled(false);

                $savedQuestion = $questionMapper->save($questionModel);
                $q_pro_id = $savedQuestion->getId();

                // Create WP question post
                $q_post_id = wp_insert_post([
                    'post_title'  => $q['title'] ?? 'Question',
                    'post_type'   => 'sfwd-question',
                    'post_status' => 'publish',
                    'post_author' => get_current_user_id(),
                    'menu_order'  => $sort,
                ]);

                // Link question post to ProQuiz and quiz
                update_post_meta($q_post_id, 'question_pro_id', $q_pro_id);
                update_post_meta($q_post_id, 'quiz_id', $quiz_post_id);
                update_post_meta($q_post_id, 'quiz_pro_id_' . $quiz_pro_id, $quiz_pro_id);

                $created_questions[] = [
                    'post_id' => $q_post_id,
                    'pro_id'  => $q_pro_id,
                    'title'   => $q['title'] ?? '',
                ];
            }

            // Step 5: Update quiz question mapping
            $question_map = [];
            foreach ($created_questions as $cq) {
                $question_map[$cq['post_id']] = $cq['pro_id'];
            }
            update_post_meta($quiz_post_id, 'ld_quiz_questions', $question_map);

            return [
                'success'            => true,
                'quiz_post_id'       => $quiz_post_id,
                'quiz_pro_id'        => $quiz_pro_id,
                'questions_created'  => $created_questions,
                'edit_url'           => admin_url("post.php?post=$quiz_post_id&action=edit"),
            ];
        },
        'permission_callback' => function () {
            return current_user_can('manage_options');
        },
    ]);
});
