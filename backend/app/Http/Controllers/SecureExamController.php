<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\StudentAnswer;
use App\Models\ExamAttempt;
use App\Services\ExamSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Crypt;

class SecureExamController extends Controller
{
    /**
     * Create a new secure exam with encrypted data
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'exam_title' => 'required|string|max:255',
            'category_id' => 'required|exists:exam_categories,id',
            'total_time' => 'required|integer|min:1',
            'password' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'questions' => 'required|array|min:1',
            'questions.*.question_text' => 'required|string',
            'questions.*.question_type' => 'required|in:multiple_choice,true_false,matching,essay,blank',
            'questions.*.topic_id' => 'nullable|exists:topics,id',
            'questions.*.explanation' => 'nullable|string',
            'questions.*.points' => 'integer|min:1',
            'questions.*.options' => 'required_if:questions.*.question_type,multiple_choice|required_if:questions.*.question_type,true_false|array',
            'questions.*.options.*.option_text' => 'required_with:questions.*.options|string',
            'questions.*.options.*.is_correct' => 'required_with:questions.*.options|boolean',
            'questions.*.answer' => 'required_if:questions.*.question_type,blank|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $teacher = $request->user();

        $exam = DB::transaction(function () use ($request, $teacher) {
            // Encrypt exam data
            $encryptedExamData = ExamSecurityService::encryptExamData([
                'exam_title' => $request->exam_title,
                'category_id' => $request->category_id,
                'total_time' => $request->total_time,
                'password' => $request->password,
                'is_active' => $request->is_active ?? true,
                'created_by' => $teacher->id,
            ]);

            $exam = Exam::create($encryptedExamData);

            // Process and encrypt questions
            foreach ($request->questions as $index => $questionData) {
                $encryptedQuestionData = ExamSecurityService::encryptQuestionData([
                    'question_text' => $questionData['question_text'],
                    'question_type' => $questionData['question_type'],
                    'topic_id' => $questionData['topic_id'] ?? null,
                    'explanation' => $questionData['explanation'] ?? null,
                    'answer' => $questionData['answer'] ?? null,
                    'points' => $questionData['points'] ?? 1,
                    'created_by' => $teacher->id,
                    'approved' => true,
                ]);

                $question = Question::create($encryptedQuestionData);
                
                // Link question to exam via pivot table with encrypted context if needed
                // Note: pivot table fields (order_number, points) are not currently encrypted in ExamSecurityService
                $exam->questions()->attach($question->id, [
                    'order_number' => $index + 1,
                    'points' => $questionData['points'] ?? 1,
                ]);

                // Process and encrypt options if present
                if (isset($questionData['options'])) {
                    $encryptedOptions = ExamSecurityService::encryptQuestionOptions($questionData['options']);
                    
                    foreach ($encryptedOptions as $optionData) {
                        QuestionOption::create([
                            'question_id' => $question->id,
                            'option_text' => $optionData['option_text'],
                            'is_correct' => $optionData['is_correct'] ?? false,
                        ]);
                    }
                }
            }

            return $exam;
        });

        // Generate integrity checksum
        $checksum = ExamSecurityService::generateExamChecksum($exam);

        return response()->json([
            'message' => 'Secure exam created successfully',
            'exam_id' => $exam->id,
            'checksum' => $checksum,
            'created_at' => $exam->created_at,
        ], 201);
    }

    /**
     * Get secure exam with decrypted data (only for authorized users)
     */
    public function show(Request $request, $id)
    {
        $teacher = $request->user();
        $exam = Exam::where('id', $id)
            ->where('created_by', $teacher->id)
            ->with(['questions.options', 'category'])
            ->firstOrFail();

        // Verify exam integrity
        if ($request->has('checksum')) {
            $isValid = ExamSecurityService::verifyExamIntegrity($exam, $request->checksum);
            if (!$isValid) {
                return response()->json(['error' => 'Exam integrity verification failed'], 422);
            }
        }

        // Decrypt exam and question data
        $decryptedExam = ExamSecurityService::decryptExamData($exam);
        $decryptedQuestions = [];

        foreach ($exam->questions as $question) {
            $decryptedQuestion = ExamSecurityService::decryptQuestionData($question);
            
            // Decrypt options
            if ($question->options) {
                $decryptedQuestion['options'] = ExamSecurityService::decryptQuestionOptions($question->options);
            }
            
            $decryptedQuestions[] = $decryptedQuestion;
        }

        $decryptedExam['questions'] = $decryptedQuestions;

        return response()->json([
            'exam' => $decryptedExam,
            'checksum' => ExamSecurityService::generateExamChecksum($exam),
        ]);
    }

    /**
     * Start secure exam session for student
     */
    public function startExam(Request $request, $examId)
    {
        $student = $request->user();
        
        $exam = Exam::findOrFail($examId);
        
        // Verify exam password if required
        if ($exam->password) {
            $request->validate([
                'exam_password' => 'required|string'
            ]);
            
            if (!ExamSecurityService::verifyExamPassword($exam, $request->exam_password)) {
                return response()->json(['error' => 'Invalid exam password'], 403);
            }
        }

        // Generate secure access token
        $accessToken = ExamSecurityService::generateExamAccessToken($exam, $student->id);
        
        // Create exam attempt
        $attempt = ExamAttempt::create([
            'exam_id' => $examId,
            'student_id' => $student->id,
            'started_at' => now(),
            'access_token' => $accessToken,
        ]);

        // Get questions with decrypted data through the pivot table
        $questions = Question::join('exam_questions', 'questions.id', '=', 'exam_questions.question_id')
            ->where('exam_questions.exam_id', $examId)
            ->with('options')
            ->select('questions.*', 'exam_questions.order_number', 'exam_questions.points')
            ->orderBy('exam_questions.order_number')
            ->get();

        $decryptedQuestions = [];
        foreach ($questions as $question) {
            $decryptedQuestion = ExamSecurityService::decryptQuestionData($question);
            
            // Decrypt options but remove correct answers for students
            if ($question->options) {
                $options = ExamSecurityService::decryptQuestionOptions($question->options);
                $decryptedQuestion['options'] = collect($options)->map(function ($option) {
                    unset($option['is_correct']); // Remove correct answer
                    return $option;
                })->toArray();
            }
            
            // Remove answer for students
            unset($decryptedQuestion['answer']);
            
            $decryptedQuestions[] = $decryptedQuestion;
        }

        return response()->json([
            'attempt_id' => $attempt->id,
            'access_token' => $accessToken,
            'exam' => [
                'id' => $exam->id,
                'title' => $this->decryptField($exam->exam_title),
                'total_time' => $exam->total_time,
                'questions' => $decryptedQuestions,
            ],
            'started_at' => $attempt->started_at,
            'expires_at' => now()->addMinutes($exam->total_time + 30),
        ]);
    }

    /**
     * Submit secure exam answer
     */
    public function submitAnswer(Request $request, $attemptId)
    {
        $validator = Validator::make($request->all(), [
            'question_id' => 'required|exists:questions,id',
            'selected_answer' => 'required|string',
            'text_answer' => 'nullable|string',
            'access_token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Validate access token
        $tokenValidation = ExamSecurityService::validateExamAccessToken($request->access_token);
        if (!$tokenValidation['valid']) {
            return response()->json(['error' => $tokenValidation['error']], 403);
        }

        $student = $request->user();
        $attempt = ExamAttempt::where('id', $attemptId)
            ->where('user_id', $student->id)
            ->firstOrFail();

        // Check if attempt is still valid
        if ($attempt->completed_at || $attempt->expired_at < now()) {
            return response()->json(['error' => 'Exam attempt expired or completed'], 403);
        }

        // Encrypt and store answer
        $encryptedAnswer = ExamSecurityService::encryptStudentAnswer([
            'exam_attempt_id' => $attemptId,
            'question_id' => $request->question_id,
            'student_id' => $student->id,
            'selected_answer' => $request->selected_answer,
            'text_answer' => $request->text_answer,
            'answered_at' => now(),
        ]);

        // Update or create student answer
        StudentAnswer::updateOrCreate(
            [
                'exam_attempt_id' => $attemptId,
                'question_id' => $request->question_id,
                'student_id' => $student->id,
            ],
            $encryptedAnswer
        );

        return response()->json(['message' => 'Answer submitted securely']);
    }

    /**
     * Complete secure exam
     */
    public function completeExam(Request $request, $attemptId)
    {
        $validator = Validator::make($request->all(), [
            'access_token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Validate access token
        $tokenValidation = ExamSecurityService::validateExamAccessToken($request->access_token);
        if (!$tokenValidation['valid']) {
            return response()->json(['error' => $tokenValidation['error']], 403);
        }

        $student = $request->user();
        $attempt = ExamAttempt::where('id', $attemptId)
            ->where('user_id', $student->id)
            ->firstOrFail();

        // Complete the attempt
        $attempt->update([
            'completed_at' => now(),
            'expired_at' => now(),
        ]);

        // Calculate score (with decrypted answers)
        $answers = StudentAnswer::where('exam_attempt_id', $attemptId)->get();
        $totalQuestions = $answers->count();
        $correctAnswers = 0;

        foreach ($answers as $answer) {
            $decryptedAnswer = ExamSecurityService::decryptStudentAnswer($answer);
            $question = Question::find($answer->question_id);
            $correctAnswer = $this->decryptField($question->answer);
            
            if ($decryptedAnswer['selected_answer'] === $correctAnswer) {
                $correctAnswers++;
            }
        }

        $score = $totalQuestions > 0 ? ($correctAnswers / $totalQuestions) * 100 : 0;

        return response()->json([
            'message' => 'Exam completed successfully',
            'attempt_id' => $attemptId,
            'score' => round($score, 2),
            'total_questions' => $totalQuestions,
            'correct_answers' => $correctAnswers,
            'completed_at' => $attempt->completed_at,
        ]);
    }

    /**
     * Decrypt a single field
     */
    protected function decryptField(string $value): string
    {
        try {
            return Crypt::decrypt($value);
        } catch (\Exception $e) {
            \Log::error('Decryption failed for field', [
                'error' => $e->getMessage(),
                'value_length' => strlen($value)
            ]);
            return $value; // Fallback to original value
        }
    }
}
