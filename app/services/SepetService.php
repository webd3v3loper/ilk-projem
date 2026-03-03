<?php
declare(strict_types=1);

class SepetService
{
    private function key(string $token): string
    {
        // Token'ı güvenli bir anahtar haline getiriyoruz
        $token = preg_replace('/[^a-zA-Z0-9_\-]/', '', $token);
        return 'cart_' . $token;
    }

    public function all(string $token): array
    {
        $key = $this->key($token);
        $cart = $_SESSION[$key] ?? [];
        return is_array($cart) ? $cart : [];
    }

    public function add(string $token, int $productId, int $qty = 1): void
    {
        if ($productId <= 0) return;
        if ($qty <= 0) $qty = 1;

        $key = $this->key($token);
        $cart = $this->all($token);

        $cart[$productId] = (int)($cart[$productId] ?? 0) + $qty;
        $_SESSION[$key] = $cart;
    }

    public function setQty(string $token, int $productId, int $qty): void
    {
        if ($productId <= 0) return;

        $key = $this->key($token);
        $cart = $this->all($token);

        if ($qty <= 0) {
            unset($cart[$productId]);
        } else {
            $cart[$productId] = $qty;
        }

        $_SESSION[$key] = $cart;
    }

    public function remove(string $token, int $productId): void
    {
        if ($productId <= 0) return;

        $key = $this->key($token);
        $cart = $this->all($token);

        unset($cart[$productId]);
        $_SESSION[$key] = $cart;
    }

    public function clear(string $token): void
    {
        $key = $this->key($token);
        unset($_SESSION[$key]);
    }

    public function count(string $token): int
    {
        $cart = $this->all($token);
        $sum = 0;

        foreach ($cart as $qty) {
            $sum += (int)$qty;
        }
        return $sum;
    }
}