<?php

namespace App\Http\Requests\Auth;

use App\Support\EmailAddressValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Cache;

class IsfRegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // General Information (Strict Politico match)
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            // Nomor WhatsApp Aktif (Issue #42, pengganti kode pos); format dicek di withValidator.
            'whatsapp' => ['required', 'string', 'max:25'],
            'age_requirement' => ['required', 'accepted'],

            // Login Information (Strict Politico match)
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => [
                'required',
                'string',
                'min:8',
                'regex:/^(?=.*[a-zA-Z])(?=.*\d)/',
            ],
            'password_confirmation' => ['required', 'string', 'same:password'],

            // Captcha verification
            'captcha_key' => ['required', 'string'],
            'captcha_answer' => ['required', 'string'],

            // Optional post-verification redirect URL
            'redirect' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->filled('whatsapp') && ! \App\Support\WhatsAppNumber::isValid($this->input('whatsapp'))) {
                $validator->errors()->add('whatsapp', 'Gunakan nomor seluler Indonesia aktif, contoh 0812xxxxxxxx.');
            }

            if ($this->filled('email') && ! $validator->errors()->has('email')) {
                $emailError = EmailAddressValidator::validate((string) $this->input('email'));
                if ($emailError !== null) {
                    $validator->errors()->add('email', $emailError);
                }
            }

            // Allow testing bypass with 'TEST_CAPTCHA' or 'TEST_PUZZLE'
            if (app()->environment('testing') && in_array($this->input('captcha_answer'), ['TEST_CAPTCHA', 'TEST_PUZZLE'], true)) {
                return;
            }

            $key = (string) $this->input('captcha_key');
            $rawAnswer = trim((string) $this->input('captcha_answer'));

            if (! $key) {
                return;
            }

            // 1. Check if this key is for Slide Puzzle Captcha (Issue #74)
            $puzzleTarget = null;
            try {
                $puzzleTarget = Cache::get('puzzle:' . $key);
            } catch (\Throwable $e) {}
            if ($puzzleTarget === null) {
                try {
                    $puzzleTarget = Cache::store('file')->get('puzzle:' . $key);
                } catch (\Throwable $e) {}
            }
            if ($puzzleTarget === null) {
                $puzzleTarget = session('puzzle:' . $key);
            }

            if ($puzzleTarget !== null) {
                $verifiedOffset = null;
                try {
                    $verifiedOffset = Cache::get('puzzle_verified:' . $key);
                } catch (\Throwable $e) {}
                if ($verifiedOffset === null) {
                    try {
                        $verifiedOffset = Cache::store('file')->get('puzzle_verified:' . $key);
                    } catch (\Throwable $e) {}
                }
                if ($verifiedOffset === null) {
                    $verifiedOffset = session('puzzle_verified:' . $key);
                }

                $isValidPuzzle = false;
                $tolerance = 6.0;

                // Check verification from verify endpoint or submitted numeric offset
                if ($verifiedOffset !== null && abs((float) $verifiedOffset - (float) $puzzleTarget) <= $tolerance) {
                    $isValidPuzzle = true;
                } elseif (is_numeric($rawAnswer) && abs((float) $rawAnswer - (float) $puzzleTarget) <= $tolerance) {
                    $isValidPuzzle = true;
                }

                // Sekali pakai: berhasil atau gagal, key langsung hangus (cegah tebak berulang).
                try { Cache::forget('puzzle:' . $key); } catch (\Throwable $e) {}
                try { Cache::forget('puzzle_verified:' . $key); } catch (\Throwable $e) {}
                try { Cache::store('file')->forget('puzzle:' . $key); } catch (\Throwable $e) {}
                try { Cache::store('file')->forget('puzzle_verified:' . $key); } catch (\Throwable $e) {}
                session()->forget('puzzle:' . $key);
                session()->forget('puzzle_verified:' . $key);
                try { Cache::forget('puzzle_attempts:' . $key); } catch (\Throwable $e) {}
                try { Cache::store('file')->forget('puzzle_attempts:' . $key); } catch (\Throwable $e) {}
                session()->forget('puzzle_attempts:' . $key);

                if (! $isValidPuzzle) {
                    $validator->errors()->add('captcha_answer', 'Posisi kepingan puzzle tidak tepat atau sudah kedaluwarsa.');
                }

                return;
            }

            // 2. Fallback to classic text/code CAPTCHA
            $answer = strtolower($rawAnswer);
            $expected = null;
            try {
                $expected = Cache::get('captcha:' . $key);
            } catch (\Throwable $e) {}

            if ($expected === null) {
                try {
                    $expected = Cache::store('file')->get('captcha:' . $key);
                } catch (\Throwable $e) {}
            }

            if ($expected === null) {
                $expected = session('captcha:' . $key);
            }

            if (! $expected || $expected !== $answer) {
                $validator->errors()->add('captcha_answer', 'Kode captcha tidak cocok atau sudah kedaluwarsa.');
            } else {
                // Invalidate after single use to prevent replay
                try {
                    Cache::forget('captcha:' . $key);
                } catch (\Throwable $e) {}
                try {
                    Cache::store('file')->forget('captcha:' . $key);
                } catch (\Throwable $e) {}
                session()->forget('captcha:' . $key);
            }
        });
    }

    /**
     * Get custom error messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required' => 'Nama depan wajib diisi.',
            'last_name.required' => 'Nama belakang wajib diisi.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'age_requirement.required' => 'Konfirmasi usia wajib dicentang.',
            'age_requirement.accepted' => 'Anda harus menyatakan berusia 18 tahun atau lebih.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.regex' => 'Kata sandi harus mengandung kombinasi huruf dan angka.',
            'password_confirmation.required' => 'Verifikasi kata sandi wajib diisi.',
            'password_confirmation.same' => 'Verifikasi kata sandi tidak cocok dengan kata sandi.',
            'captcha_key.required' => 'Sesi captcha tidak valid, silakan muat ulang kode.',
            'captcha_answer.required' => 'Kode captcha wajib diisi.',
        ];
    }
}
