<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Contracts\Encryption\Encrypter;
use App\Models\Exam;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\StudentAnswer;

class ExamSecurityService
{
    /**
     * Encrypt sensitive exam data before storage
     */
    public static function encryptExamData(array $examData): array
    {
        $encryptedData = $examData;
        
        // Encrypt exam title
        if (isset($encryptedData['exam_title'])) {
            $encryptedData['exam_title'] = self::encryptField($encryptedData['exam_title']);
        }
        
        // Encrypt exam password if present
        if (isset($encryptedData['password']) && !empty($encryptedData['password'])) {
            $encryptedData['password'] = Hash::make($encryptedData['password']);
        }
        
        return $encryptedData;
    }
    
    /**
     * Decrypt exam data for display
     */
    public static function decryptExamData(Exam $exam): array
    {
        $examData = $exam->toArray();
        
        // Decrypt exam title
        if (isset($examData['exam_title'])) {
            $examData['exam_title'] = self::decryptField($examData['exam_title']);
        }
        
        // Don't decrypt password - it should remain hashed
        unset($examData['password']);
        
        return $examData;
    }
    
    /**
     * Encrypt question data before storage
     */
    public static function encryptQuestionData(array $questionData): array
    {
        $encryptedData = $questionData;
        
        // Encrypt question text
        if (isset($encryptedData['question_text'])) {
            $encryptedData['question_text'] = self::encryptField($encryptedData['question_text']);
        }
        
        // Encrypt explanation if present
        if (isset($encryptedData['explanation']) && !empty($encryptedData['explanation'])) {
            $encryptedData['explanation'] = self::encryptField($encryptedData['explanation']);
        }
        
        // Encrypt answer if present
        if (isset($encryptedData['answer']) && !empty($encryptedData['answer'])) {
            $encryptedData['answer'] = self::encryptField($encryptedData['answer']);
        }
        
        return $encryptedData;
    }
    
    /**
     * Decrypt question data for display
     */
    public static function decryptQuestionData(Question $question): array
    {
        $questionData = $question->toArray();
        
        // Decrypt question text
        if (isset($questionData['question_text'])) {
            $questionData['question_text'] = self::decryptField($questionData['question_text']);
        }
        
        // Decrypt explanation if present
        if (isset($questionData['explanation']) && !empty($questionData['explanation'])) {
            $questionData['explanation'] = self::decryptField($questionData['explanation']);
        }
        
        // Decrypt answer if present
        if (isset($questionData['answer']) && !empty($questionData['answer'])) {
            $questionData['answer'] = self::decryptField($questionData['answer']);
        }
        
        return $questionData;
    }
    
    /**
     * Encrypt question options
     */
    public static function encryptQuestionOptions(array $options): array
    {
        $encryptedOptions = [];
        
        foreach ($options as $option) {
            $encryptedOption = $option;
            
            // Encrypt option text
            if (isset($encryptedOption['option_text'])) {
                $encryptedOption['option_text'] = self::encryptField($encryptedOption['option_text']);
            }
            
            $encryptedOptions[] = $encryptedOption;
        }
        
        return $encryptedOptions;
    }
    
    /**
     * Decrypt question options
     */
    public static function decryptQuestionOptions($options): array
    {
        $decryptedOptions = [];
        
        foreach ($options as $option) {
            $decryptedOption = $option;
            
            // Decrypt option text
            if (isset($decryptedOption['option_text'])) {
                $decryptedOption['option_text'] = self::decryptField($decryptedOption['option_text']);
            }
            
            $decryptedOptions[] = $decryptedOption;
        }
        
        return $decryptedOptions;
    }
    
    /**
     * Encrypt student answer before storage
     */
    public static function encryptStudentAnswer(array $answerData): array
    {
        $encryptedData = $answerData;
        
        // Encrypt selected answer
        if (isset($encryptedData['selected_answer'])) {
            $encryptedData['selected_answer'] = self::encryptField($encryptedData['selected_answer']);
        }
        
        // Encrypt text answer if present
        if (isset($encryptedData['text_answer']) && !empty($encryptedData['text_answer'])) {
            $encryptedData['text_answer'] = self::encryptField($encryptedData['text_answer']);
        }
        
        return $encryptedData;
    }
    
    /**
     * Decrypt student answer for display
     */
    public static function decryptStudentAnswer(StudentAnswer $answer): array
    {
        $answerData = $answer->toArray();
        
        // Decrypt selected answer
        if (isset($answerData['selected_answer'])) {
            $answerData['selected_answer'] = self::decryptField($answerData['selected_answer']);
        }
        
        // Decrypt text answer if present
        if (isset($answerData['text_answer']) && !empty($answerData['text_answer'])) {
            $answerData['text_answer'] = self::decryptField($answerData['text_answer']);
        }
        
        return $answerData;
    }
    
    /**
     * Encrypt a single field
     */
    private static function encryptField(string $value): string
    {
        try {
            return Crypt::encrypt($value);
        } catch (\Exception $e) {
            \Log::error('Encryption failed for field', [
                'error' => $e->getMessage(),
                'value_length' => strlen($value)
            ]);
            return $value; // Fallback to original value
        }
    }
    
    /**
     * Decrypt a single field
     */
    private static function decryptField(string $value): string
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
    
    /**
     * Verify exam password
     */
    public static function verifyExamPassword(Exam $exam, string $password): bool
    {
        if (empty($exam->password)) {
            return true; // No password required
        }
        
        return Hash::check($password, $exam->password);
    }
    
    /**
     * Generate secure exam access token
     */
    public static function generateExamAccessToken(Exam $exam, int $studentId): string
    {
        $payload = [
            'exam_id' => $exam->id,
            'student_id' => $studentId,
            'timestamp' => now()->timestamp,
            'expires_at' => now()->addMinutes($exam->total_time + 30)->timestamp, // Exam time + 30 minutes buffer
        ];
        
        return Crypt::encrypt($payload);
    }
    
    /**
     * Validate exam access token
     */
    public static function validateExamAccessToken(string $token): array
    {
        try {
            $payload = Crypt::decrypt($token);
            
            // Check if token has expired
            if (now()->timestamp > $payload['expires_at']) {
                return ['valid' => false, 'error' => 'Token expired'];
            }
            
            return ['valid' => true, 'payload' => $payload];
        } catch (\Exception $e) {
            return ['valid' => false, 'error' => 'Invalid token'];
        }
    }
    
    /**
     * Generate exam checksum for integrity verification
     */
    public static function generateExamChecksum(Exam $exam): string
    {
        $data = [
            'id' => $exam->id,
            'title' => $exam->exam_title,
            'time' => $exam->total_time,
            'questions_count' => $exam->questions_count,
            'created_at' => $exam->created_at->timestamp,
        ];
        
        return hash('sha256', json_encode($data));
    }
    
    /**
     * Verify exam integrity
     */
    public static function verifyExamIntegrity(Exam $exam, string $checksum): bool
    {
        $currentChecksum = self::generateExamChecksum($exam);
        return hash_equals($currentChecksum, $checksum);
    }
}
