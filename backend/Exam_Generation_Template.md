# Exam Question Generation Directive

## 1. Goal
To generate high-quality, audit-compliant exam questions that map perfectly to our standardized database schema.

## 2. Database Hierarchy (Strict Integrity)
Every question must map to this exact hierarchy. Ensure accuracy in naming to prevent duplicate course/chapter/topic entries.

*   **Course** (Top Level)
*   **Chapter** (Must belong to a specific Course)
*   **Topic** (Must belong to a specific Chapter)
*   **Question** (Must belong to a specific Topic)

## 3. Mandatory Quality Audit (Discard/Rewrite Rules)
Before outputting any question, apply these filters:

1.  **Discard:** Questions that rely on missing figures, graphs, or essential data.
2.  **Discard/Rewrite:** Questions that are ambiguous, logically flawed, technically imprecise, or have multiple correct/defective options.
3.  **Standardize:** Assign a **Bloom’s Taxonomy** level (*Remember, Understand, Apply, Analyze, Evaluate, Create*) and a **Difficulty** level (*Easy, Moderate, Hard*).

## 4. Required JSON Output Format
Output ONLY raw JSON. No introductory or concluding text.

```json
[
  {
    "metadata": {
      "course": "Exact Course Name",
      "chapter": "Exact Chapter Name",
      "topic": "Exact Topic Name"
    },
    "question": "Question text here",
    "type": "Conceptual/Numerical/Ranking",
    "bloom": "Remember/Understand/Apply/Analyze/Evaluate/Create",
    "difficulty": "Easy/Moderate/Hard",
    "options": [
      {"label": "A", "text": "Option text"},
      {"label": "B", "text": "Option text"},
      {"label": "C", "text": "Option text"},
      {"label": "D", "text": "Option text"}
    ],
    "correct_answer": "Label (e.g., A)",
    "explanation": "Clear explanation of why this answer is correct."
  }
]
```

## 5. Instructions for AI/Users
1.  Review raw source material.
2.  Perform the **Quality Audit** (discarding/rewriting where necessary).
3.  Format valid questions into the **JSON** block above.
