<?php

namespace App\Support\Mail;

/** What the mailbox sync needs from a server (the IMAP client; an in-memory one in tests). */
interface MailServer
{
    public function login(string $user, string $password): void;

    public function select(string $folder): array;

    public function sizesFrom(int $from): array;

    public function sizesOfLast(int $n, int $exists): array;

    public function fetch(int $uid, bool $headerOnly = false): ?string;

    public function logout(): void;
}
