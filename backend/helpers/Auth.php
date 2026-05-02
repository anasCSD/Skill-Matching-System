<?php
// backend/helpers/Auth.php

class Auth {

    // Simple JWT implementation (no external library needed)
    public static function generateToken(array $payload): string {
        $header = base64_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload['iat'] = time();
        $payload['exp'] = time() + JWT_EXPIRY;
        $payloadEncoded = base64_encode(json_encode($payload));
        $signature = base64_encode(hash_hmac('sha256', "$header.$payloadEncoded", JWT_SECRET, true));
        return "$header.$payloadEncoded.$signature";
    }

    public static function validateToken(string $token): ?array {
        $parts = explode('.', $token);
        if (count($parts) !== 3) return null;

        [$header, $payload, $signature] = $parts;
        $expectedSig = base64_encode(hash_hmac('sha256', "$header.$payload", JWT_SECRET, true));

        if (!hash_equals($signature, $expectedSig)) return null;

        $data = json_decode(base64_decode($payload), true);
        if (!$data || $data['exp'] < time()) return null;

        return $data;
    }

    public static function getBearerToken(): ?string {
        $headers = getallheaders();
        $auth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        if (preg_match('/Bearer\s+(.+)/i', $auth, $m)) return $m[1];
        return null;
    }

    public static function requireAuth(): array {
        $token = self::getBearerToken();
        if (!$token) respondError('Unauthorized - No token', 401);
        $payload = self::validateToken($token);
        if (!$payload) respondError('Unauthorized - Invalid token', 401);
        return $payload;
    }

    public static function requireRole(string $role): array {
        $payload = self::requireAuth();
        if ($payload['role'] !== $role) respondError('Forbidden', 403);
        return $payload;
    }

    public static function hashPassword(string $password): string {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    public static function verifyPassword(string $password, string $hash): bool {
        return password_verify($password, $hash);
    }
}