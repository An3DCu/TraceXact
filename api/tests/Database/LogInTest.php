<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

final class LogInTest extends RouteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->register('casey@example.test', 'correct horse');
    }

    public function testTheRightPasswordSignsIn(): void
    {
        $answer = $this->post('/api/auth/login', ['email' => 'casey@example.test', 'password' => 'correct horse']);

        self::assertSame(200, $answer->status);
        self::assertSame(900, $answer->json()['expires_in']);
        self::assertSame(['tx_refresh', 'tx_csrf'], array_keys(self::cookies($answer)));
    }

    public function testTheEmailIsMatchedInAnyCapitals(): void
    {
        $answer = $this->post('/api/auth/login', ['email' => ' Casey@Example.TEST', 'password' => 'correct horse']);

        self::assertSame(200, $answer->status);
    }

    public function testAnAccentOrWideLetterIsAnotherEmail(): void
    {
        // MySQL's collation matches these to casey@example.test. Each would get its own 5 tries.
        foreach (['cásey@example.test', 'ｃasey@example.test'] as $email) {
            $answer = $this->post('/api/auth/login', ['email' => $email, 'password' => 'correct horse']);

            self::assertSame(401, $answer->status, $email);
        }
    }

    public function testEachLogInStartsItsOwnChain(): void
    {
        $this->post('/api/auth/login', ['email' => 'casey@example.test', 'password' => 'correct horse']);

        // Register started one chain and log in started another.
        self::assertSame(2, self::number('SELECT COUNT(DISTINCT family_id) FROM refresh_tokens'));
    }

    public function testAWrongPasswordAndAnUnknownEmailGetTheSameAnswer(): void
    {
        $wrong = $this->post('/api/auth/login', ['email' => 'casey@example.test', 'password' => 'wrong horse']);
        $unknown = $this->post('/api/auth/login', ['email' => 'nobody@example.test', 'password' => 'correct horse']);

        self::assertSame(401, $wrong->status);
        self::assertSame(
            ['type' => 'about:blank', 'title' => 'Wrong email or password.', 'status' => 401],
            $wrong->json(),
        );
        self::assertSame($wrong->status, $unknown->status);
        self::assertSame($wrong->body, $unknown->body);
        self::assertNull($wrong->header('Set-Cookie'));
    }

    public function testAPasswordOver128CharactersIsWrong(): void
    {
        $answer = $this->post('/api/auth/login', ['email' => 'casey@example.test', 'password' => str_repeat('a', 129)]);

        self::assertSame(401, $answer->status);
        self::assertSame('Wrong email or password.', $answer->json()['title']);
    }

    public function testMissingFieldsAreNamed(): void
    {
        $answer = $this->post('/api/auth/login', ['email' => 'casey@example.test']);

        self::assertSame(400, $answer->status);
        self::assertSame(
            [['field' => 'password', 'code' => 'missing', 'detail' => 'Write a password.']],
            $answer->json()['problems'],
        );
    }
}
