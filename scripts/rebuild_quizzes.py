#!/usr/bin/env python3
"""
Batch rebuild LearnDash quizzes using the quiz-creator and quiz-linker snippets.

Usage:
  1. Update AUTH, BASE, and COURSE_ID with your site details
  2. Define your QUIZZES list with lesson IDs and questions
  3. Run: python rebuild_quizzes.py
"""

import json
import subprocess
import time
import sys

# ── Configuration ─────────────────────────────────────────────────────
AUTH = "user@example.com:XXXX XXXX XXXX XXXX XXXX XXXX"  # WP Application Password
BASE = "https://yoursite.com/wp-json"
COURSE_ID = 8507

# ── Quiz definitions ──────────────────────────────────────────────────

QUIZZES = [
    {
        "lesson_id": 8728,
        "quiz_title": "Module 1: Knowledge Check",
        "questions": [
            {
                "title": "Q1 - Example question",
                "question": "<p>What is the correct answer?</p>",
                "answers": [
                    {"answer": "Wrong answer A", "correct": False},
                    {"answer": "Correct answer B", "correct": True},
                    {"answer": "Wrong answer C", "correct": False},
                    {"answer": "Wrong answer D", "correct": False}
                ],
                "correct_msg": "<p>Correct! Explanation.</p>",
                "incorrect_msg": "<p>Incorrect. Explanation.</p>"
            }
        ]
    },
]


def call_api(endpoint, payload):
    """Call a WordPress REST API endpoint via curl."""
    cmd = [
        "curl", "-s",
        "-u", AUTH,
        "-X", "POST",
        f"{BASE}{endpoint}",
        "-H", "Content-Type: application/json",
        "-d", json.dumps(payload)
    ]
    result = subprocess.run(cmd, capture_output=True, text=True)
    try:
        return json.loads(result.stdout)
    except json.JSONDecodeError:
        print(f"ERROR: Non-JSON response from {endpoint}")
        print(f"  stdout: {result.stdout[:500]}")
        return None


def create_quiz(lesson_id, quiz_title, questions):
    """Create a quiz with questions using the quiz-creator snippet."""
    payload = {
        "course_id": COURSE_ID,
        "lesson_id": lesson_id,
        "quiz_title": quiz_title,
        "questions": questions
    }
    return call_api("/testquiz/v1/create", payload)


def link_quizzes(lesson_quiz_map):
    """Link quizzes to lessons using the quiz-linker snippet."""
    payload = {
        "course_id": COURSE_ID,
        "lesson_quiz_map": lesson_quiz_map
    }
    return call_api("/emprx/v1/set-steps-safe", payload)


def main():
    print(f"Creating {len(QUIZZES)} quizzes for course {COURSE_ID}...")

    lesson_quiz_map = {}
    created = []

    for i, quiz_def in enumerate(QUIZZES, 1):
        lesson_id = quiz_def["lesson_id"]
        title = quiz_def["quiz_title"]
        questions = quiz_def["questions"]

        print(f"\n[{i}/{len(QUIZZES)}] Creating: {title}")
        print(f"  Lesson: {lesson_id} | Questions: {len(questions)}")

        result = create_quiz(lesson_id, title, questions)

        if result and result.get("success"):
            quiz_id = result["quiz_post_id"]
            print(f"  Created quiz {quiz_id} (ProQuiz {result['quiz_pro_id']})")
            lesson_quiz_map[str(lesson_id)] = quiz_id
            created.append(result)
        else:
            print(f"  FAILED: {result}")
            sys.exit(1)

        time.sleep(1)

    print(f"\nLinking {len(lesson_quiz_map)} quizzes to lessons...")
    link_result = link_quizzes(lesson_quiz_map)

    if link_result and link_result.get("success"):
        print("All quizzes linked successfully!")
        for item in link_result.get("linked", []):
            print(f"  Lesson {item['lesson_id']} -> Quiz {item['quiz_id']}: {item['status']}")
    else:
        print(f"Linking FAILED: {link_result}")
        sys.exit(1)

    print(f"\nDone. Quiz IDs: {[c['quiz_post_id'] for c in created]}")
    print("Next: Check WP Admin course editor, then flush permalinks if 404s.")


if __name__ == "__main__":
    main()
