<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use LogicException;
use Rashev\CommercePHP\Base\AbstractCart;

/**
 * The `cart_token` cookie of the shopping cart.
 *
 * The cookie holds a 256-bit random token (64 hex characters). Only its SHA-256
 * hash is stored in the database (see Cart_CC). The cookie is Secure, HttpOnly,
 * SameSite=Lax, Path=/ and lives 90 days; it is sent again after every change of
 * the cart, so the 90 days are counted from the last change.
 *
 * The class has no state and does not touch the database.
 *
 * Usage:
 *
 *     $cookie = new CartCookie_CC();
 *     $token  = $cookie->readToken();
 *     $cart   = new Cart_CC($pdo);
 *     if ($token === null || !$cart->loadByToken_CC($token)) {
 *         $token = $cookie->generateToken();
 *         $cart->create_CC($token);
 *     }
 *     $cookie->send($token);   // before any output
 */
class CartCookie_CC
{
    public const COOKIE_NAME = 'cart_token';

    /** 256 bits as hexadecimal text. */
    private const TOKEN_LENGTH = 64;

    public function generateToken(): string
    {
        return bin2hex(random_bytes(self::TOKEN_LENGTH / 2));
    }

    /** Returns the token of the request, or null if there is none or it is not a valid token. */
    public function readToken(): ?string
    {
        $value = $_COOKIE[self::COOKIE_NAME] ?? null;

        if (
            !is_string($value)
            || strlen($value) !== self::TOKEN_LENGTH
            || !ctype_xdigit($value)
        ) {
            return null;
        }

        return $value;
    }

    /** Sends (or renews) the cookie. Must be called before any output. */
    public function send(string $token): void
    {
        if (strlen($token) !== self::TOKEN_LENGTH || !ctype_xdigit($token)) {
            throw new LogicException('The cart token is not valid.');
        }

        if (headers_sent($file, $line)) {
            throw new LogicException("The cart cookie cannot be sent: output started in {$file}:{$line}.");
        }

        setcookie(self::COOKIE_NAME, $token, [
            'expires'  => time() + AbstractCart::LIFETIME_DAYS * 86400,
            'path'     => '/',
            'secure'   => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        // The rest of this request sees the new value too.
        $_COOKIE[self::COOKIE_NAME] = $token;
    }
}
