<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Contracts\Encryption\DecryptException;

class ConditionalEncryption implements CastsAttributes
{
    /**
     * Cache for exam encryption status to avoid redundant queries during bulk operations.
     * 
     * @var array
     */
    protected static $shouldEncryptCache = [];

    /**
     * Cast the given value.
     *
     * @param  \Illuminate\Database\Eloquent\Model  $model
     * @param  string  $key
     * @param  mixed  $value
     * @param  array  $attributes
     * @return mixed
     */
    public function get($model, $key, $value, $attributes)
    {
        if ($value === null || $value === '') {
            return $value;
        }

        // We check if it's encrypted by trying to decrypt it
        // This is safer because it handles existing data correctly
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            // If decryption fails (no key, wrong key, or plain text), return as-is
            return $value;
        }
    }

    public function set($model, $key, $value, $attributes)
    {
        if ($value === null || $value === '') {
            return $value;
        }

        // Check if encryption is required (Only for 'real-exam' category)
        $shouldEncrypt = false;
        
        try {
            // Handle Question model
            if ($model instanceof \App\Models\Question) {
                // Check if exam_id is provided in attributes (newly set or existing)
                $examId = $attributes['exam_id'] ?? $model->exam_id ?? null;
                if ($examId) {
                    if (!isset(self::$shouldEncryptCache['exam_' . $examId])) {
                        $exam = \App\Models\Exam::find($examId);
                        self::$shouldEncryptCache['exam_' . $examId] = ($exam && $exam->category && $exam->category->slug === 'real-exam');
                    }
                    $shouldEncrypt = self::$shouldEncryptCache['exam_' . $examId];
                } else {
                    // No exam_id - don't encrypt, fail safe
                    $shouldEncrypt = false;
                }
            }  
            // Handle QuestionOption model
            elseif ($model instanceof \App\Models\QuestionOption) {
                // Use DB directly or first() carefully to avoid relationship loading issues
                $question = $model->question; // Try to use already loaded relationship
                if (!$question) {
                    $question = \App\Models\Question::find($attributes['question_id'] ?? $model->question_id);
                }

                if ($question) {
                    // Check exam_id column first (backward compatibility)
                    $examId = $question->exam_id;
                    if ($examId) {
                        if (!isset(self::$shouldEncryptCache['exam_' . $examId])) {
                            $exam = \App\Models\Exam::find($examId);
                            self::$shouldEncryptCache['exam_' . $examId] = ($exam && $exam->category && $exam->category->slug === 'real-exam');
                        }
                        $shouldEncrypt = self::$shouldEncryptCache['exam_' . $examId];
                    } else {
                        // No exam_id - don't encrypt, fail safe
                        $shouldEncrypt = false;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fail safe: don't encrypt if we can't determine the category (e.g. table missing)
            $shouldEncrypt = false;
        }

        if ($shouldEncrypt) {
            return Crypt::encryptString($value);
        }

        return $value;
    }
}
