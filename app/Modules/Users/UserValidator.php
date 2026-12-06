<?php

namespace App\Modules\Users;

use App\Models\User;

/**
 * Validation for user create/update and profile edits.
 */
class UserValidator
{
    public const MIN_PASSWORD = 8;

    private array $errors = [];
    private User $users;

    public function __construct(?User $users = null)
    {
        $this->users = $users ?? new User();
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @param array $data      normalised input
     * @param int|null $userId id being updated (null when creating)
     * @param array $required  fields that must be present
     */
    public function validate(array $data, ?int $userId = null, array $required = []): bool
    {
        $this->errors = [];

        foreach ($required as $field) {
            if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
                $this->errors[$field] = $this->label($field) . ' is required';
            }
        }

        if (isset($data['username']) && !isset($this->errors['username'])) {
            if (!preg_match('/^[a-z0-9._-]{3,60}$/', $data['username'])) {
                $this->errors['username'] = 'Use 3–60 lowercase letters, numbers, dots, dashes or underscores';
            } elseif ($this->users->usernameTaken($data['username'], $userId)) {
                $this->errors['username'] = 'This username is already taken';
            }
        }

        if (isset($data['name']) && !isset($this->errors['name'])) {
            $len = function_exists('mb_strlen') ? mb_strlen($data['name']) : strlen($data['name']);
            if ($len < 2 || $len > 100) {
                $this->errors['name'] = 'Full name must be 2–100 characters';
            }
        }

        if (isset($data['email']) && !isset($this->errors['email'])) {
            if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $this->errors['email'] = 'Enter a valid email address';
            } elseif ($this->users->emailTaken($data['email'], $userId)) {
                $this->errors['email'] = 'Another account already uses this email';
            }
        }

        if (isset($data['phone']) && $data['phone'] !== '' && !isset($this->errors['phone'])) {
            $digits = preg_replace('/\D/', '', $data['phone']);
            if (!preg_match('/^\+?[0-9 ()\-.]{7,25}$/', $data['phone']) || strlen($digits) < 7 || strlen($digits) > 15) {
                $this->errors['phone'] = 'Enter a valid contact number, e.g. +91 98765 43210';
            }
        }

        if (isset($data['password']) && $data['password'] !== '' && !isset($this->errors['password'])) {
            $this->checkPassword($data['password']);
        }

        if (isset($data['role']) && !in_array($data['role'], User::ROLES, true)) {
            $this->errors['role'] = 'Role must be Super Admin or User';
        }

        if (isset($data['status']) && !in_array($data['status'], User::STATUSES, true)) {
            $this->errors['status'] = 'Status must be active or inactive';
        }

        return empty($this->errors);
    }

    public function checkPassword(string $password, string $field = 'password'): bool
    {
        if (strlen($password) < self::MIN_PASSWORD) {
            $this->errors[$field] = 'Password must be at least ' . self::MIN_PASSWORD . ' characters';
            return false;
        }
        if (strlen($password) > 200) {
            $this->errors[$field] = 'Password is too long';
            return false;
        }
        return true;
    }

    /**
     * Trim and normalise raw input. Only keys present in $input are returned.
     */
    public static function normalise(array $input): array
    {
        $out = [];
        foreach (['username', 'name', 'email', 'phone', 'password', 'role', 'status'] as $key) {
            if (!array_key_exists($key, $input) || $input[$key] === null) {
                continue;
            }
            $value = is_string($input[$key]) ? $input[$key] : (string) $input[$key];
            $out[$key] = $key === 'password' ? $value : trim($value);
        }
        if (isset($out['username'])) {
            $out['username'] = strtolower($out['username']);
        }
        if (isset($out['email'])) {
            $out['email'] = strtolower($out['email']);
        }
        return $out;
    }

    private function label(string $field): string
    {
        return [
            'username' => 'Username',
            'name' => 'Full name',
            'email' => 'Email',
            'phone' => 'Contact number',
            'password' => 'Password',
            'role' => 'Role',
        ][$field] ?? ucfirst($field);
    }
}
