<?php

declare(strict_types=1);

namespace TraceXact\Services;

use TraceXact\Http\Refusal;

/**
 * This class checks the fields of register, log in and new staff accounts. It also checks the email
 * of a person who comes back to the staff and the fields of a password reset. Every wrong field is
 * named at once.
 *
 * No detail line repeats what was sent.
 */
final class AccountRules
{
    public const PASSWORD_MIN = 8;
    public const PASSWORD_MAX = 128;
    public const EMAIL_MAX = 254;
    public const NAME_MAX = 60;

    public const WRITE_AN_EMAIL = 'Write an email.';
    public const WRITE_A_PASSWORD = 'Write a password.';
    public const WRITE_A_NAME = 'Write a name.';
    public const WRITE_AS_TEXT = 'Write this as text.';
    public const NOT_AN_EMAIL = "That doesn't look like an email.";
    public const NOT_USED_HERE = "This field isn't used here.";
    public const NEVER_ON_STAFF = 'Nobody with that email was on the staff.';
    public const ON_STAFF_ALREADY = 'That person is on the staff already.';
    public const NAME_CHARACTERS = 'Use letters, numbers, spaces and punctuation.';

    private const NEW_ACCOUNT_FIELDS = ['email', 'password', 'name'];
    private const LOG_IN_FIELDS = ['email', 'password'];

    /**
     * @param array<string, mixed> $fields
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function newAccount(array $fields): NewAccount
    {
        $problems = [];

        $email = self::text($fields, 'email', self::WRITE_AN_EMAIL, $problems);

        self::checkEmail($email, $problems);

        $password = self::newPasswordText($fields, $problems);
        $name = self::text($fields, 'name', self::WRITE_A_NAME, $problems);

        if ($name !== null && mb_strlen($name) > self::NAME_MAX) {
            $problems[] = self::problem('name', 'too_long', self::atMost(self::NAME_MAX));
        } elseif ($name !== null && preg_match('/\p{Cc}/u', $name) === 1) {
            // Tabs and line breaks are spaces by now. Any control character left is refused.
            $problems[] = self::problem('name', 'invalid', self::NAME_CHARACTERS);
        }

        self::unknown($fields, self::NEW_ACCOUNT_FIELDS, $problems);

        if ($problems !== [] || $email === null || $password === null || $name === null) {
            throw new Refusal(400, problems: $problems);
        }

        return new NewAccount($email, $password, $name);
    }

    /**
     * Log in only checks that both fields are there. Their lengths are the password check's job.
     *
     * @param array<string, mixed> $fields
     * @return array{email: string, password: string}
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function logIn(array $fields): array
    {
        $problems = [];
        $email = self::text($fields, 'email', self::WRITE_AN_EMAIL, $problems);
        $password = self::password($fields, $problems);
        self::unknown($fields, self::LOG_IN_FIELDS, $problems);

        if ($problems !== [] || $email === null || $password === null) {
            throw new Refusal(400, problems: $problems);
        }

        return ['email' => $email, 'password' => $password];
    }

    /**
     * This method reads a body that holds only an email. The way back to the staff and the reset link
     * both take one.
     *
     * @param array<string, mixed> $fields
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function onlyEmail(array $fields): string
    {
        $problems = [];
        $email = self::text($fields, 'email', self::WRITE_AN_EMAIL, $problems);
        self::checkEmail($email, $problems);
        self::unknown($fields, ['email'], $problems);

        if ($problems !== [] || $email === null) {
            throw new Refusal(400, problems: $problems);
        }

        return $email;
    }

    /**
     * This method reads a reset link's token and the new password. The token can be anything. A
     * wrong one is a dead link.
     *
     * @param array<string, mixed> $fields
     * @return array{token: string, password: string}
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function newPassword(array $fields): array
    {
        $problems = [];
        $password = self::newPasswordText($fields, $problems);
        self::unknown($fields, ['token', 'password'], $problems);

        if ($problems !== [] || $password === null) {
            throw new Refusal(400, problems: $problems);
        }

        $token = $fields['token'] ?? null;

        return ['token' => is_string($token) ? $token : '', 'password' => $password];
    }

    public static function cantComeBack(bool $isOnStaff): Refusal
    {
        $detail = $isOnStaff ? self::ON_STAFF_ALREADY : self::NEVER_ON_STAFF;

        return new Refusal(400, problems: [self::problem('email', 'invalid', $detail)]);
    }

    /**
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function checkEmail(?string $email, array &$problems): void
    {
        if ($email === null) {
            return;
        }

        if (mb_strlen($email) > self::EMAIL_MAX) {
            $problems[] = self::problem('email', 'too_long', self::atMost(self::EMAIL_MAX));
        } elseif (preg_match('/^[^@\s\p{Cc}]+@[^@\s\p{Cc}]+\.[^@\s\p{Cc}]+$/uD', $email) !== 1) {
            $problems[] = self::problem('email', 'invalid', self::NOT_AN_EMAIL);
        }
    }

    /**
     * This method reads a text field. An email is lowercased. Spaces at either end go. Inside a
     * name each run of spaces becomes one.
     *
     * @param array<string, mixed> $fields
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function text(array $fields, string $field, string $missing, array &$problems): ?string
    {
        $value = $fields[$field] ?? null;

        if ($value === null) {
            $problems[] = self::problem($field, 'missing', $missing);

            return null;
        }

        if (!is_string($value)) {
            $problems[] = self::problem($field, 'invalid', self::WRITE_AS_TEXT);

            return null;
        }

        $value = (string) preg_replace('/^\s+|\s+$/uD', '', $value);

        if ($field === 'name') {
            $value = (string) preg_replace('/\s+/u', ' ', $value);
        }

        if ($field === 'email') {
            $value = mb_strtolower($value);
        }

        if ($value === '') {
            $problems[] = self::problem($field, 'missing', $missing);

            return null;
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function newPasswordText(array $fields, array &$problems): ?string
    {
        $password = self::password($fields, $problems);
        $length = $password === null ? null : mb_strlen($password);

        if ($length !== null && $length < self::PASSWORD_MIN) {
            $problems[] = self::problem(
                'password',
                'too_short',
                'Use at least ' . self::PASSWORD_MIN . ' characters.',
            );
        } elseif ($length !== null && $length > self::PASSWORD_MAX) {
            $problems[] = self::problem('password', 'too_long', self::atMost(self::PASSWORD_MAX));
        }

        return $password;
    }

    /**
     * A password is never trimmed.
     *
     * @param array<string, mixed> $fields
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function password(array $fields, array &$problems): ?string
    {
        $value = $fields['password'] ?? null;

        if ($value === null || $value === '') {
            $problems[] = self::problem('password', 'missing', self::WRITE_A_PASSWORD);

            return null;
        }

        if (!is_string($value)) {
            $problems[] = self::problem('password', 'invalid', self::WRITE_AS_TEXT);

            return null;
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string> $known
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function unknown(array $fields, array $known, array &$problems): void
    {
        foreach (array_keys($fields) as $field) {
            if (!in_array((string) $field, $known, true)) {
                $problems[] = self::problem((string) $field, 'unknown', self::NOT_USED_HERE);
            }
        }
    }

    private static function atMost(int $characters): string
    {
        return "Use at most {$characters} characters.";
    }

    /**
     * @return array{field: string, code: string, detail: string}
     */
    private static function problem(string $field, string $code, string $detail): array
    {
        return ['field' => $field, 'code' => $code, 'detail' => $detail];
    }
}
