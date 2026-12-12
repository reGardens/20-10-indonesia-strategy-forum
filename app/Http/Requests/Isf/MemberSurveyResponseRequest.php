<?php

namespace App\Http\Requests\Isf;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class MemberSurveyResponseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user();
    }

    public function rules(): array
    {
        return [
            'answers' => ['nullable', 'array', 'max:200'],
            'demographics' => ['nullable', 'array', 'max:20'],
            'demographics.*' => ['nullable', 'string', 'max:255'],
            'current_step' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $answers = $this->input('answers');
            if (! is_array($answers)) {
                return;
            }

            foreach ($answers as $key => $value) {
                if (! is_string($key) && ! is_int($key)) {
                    $v->errors()->add('answers', 'Format kunci jawaban survei tidak valid.');
                    return;
                }
                if (strlen((string) $key) > 100) {
                    $v->errors()->add("answers.{$key}", 'Kunci pertanyaan terlalu panjang.');
                    return;
                }

                if (! $this->isValidAnswerValue($value)) {
                    $v->errors()->add("answers.{$key}", 'Format nilai jawaban survei tidak valid.');
                    return;
                }
            }
        });
    }

    private function isValidAnswerValue(mixed $value): bool
    {
        if (is_null($value) || is_bool($value) || is_int($value) || is_float($value)) {
            return true;
        }
        if (is_string($value)) {
            return mb_strlen($value) <= 5000;
        }
        if (is_array($value)) {
            if (count($value) > 50) {
                return false;
            }
            foreach ($value as $item) {
                if (! is_string($item) && ! is_int($item) && ! is_float($item) && ! is_bool($item)) {
                    return false;
                }
                if (is_string($item) && mb_strlen($item) > 500) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }
}
