<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    public $timestamps = false;

    protected $authPasswordName = 'password_hash';

    protected $hidden = ['password_hash'];

    public function canManageEquipment(): bool
    {
        return $this->is_active && DB::table('roles')
            ->where('id', $this->role_id)->where('code', 'staff')->exists();
    }

    public function canAccessBorrowing(): bool
    {
        return $this->is_active && DB::table('roles')
            ->where('id', $this->role_id)->whereIn('code', ['staff', 'borrower'])->exists();
    }

    public function homePath(): string
    {
        return '/equipment';
    }

    public function canAccessIntendedUrl(string $url, string $expectedHost): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }
        if (isset($parts['host']) && strcasecmp((string) $parts['host'], $expectedHost) !== 0) {
            return false;
        }

        $path = '/'.ltrim((string) ($parts['path'] ?? '/'), '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }
        if (in_array($path, ['/', '/login', '/logout', '/register'], true)) {
            return false;
        }

        if ($this->canManageEquipment()) {
            foreach (['/equipment', '/inventory', '/inventory-sessions', '/qr', '/borrowing', '/maintenance', '/history'] as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                    return true;
                }
            }
            return false;
        }

        if (!$this->is_active) {
            return false;
        }

        if ($path === '/equipment' || preg_match('#^/equipment/\d+$#', $path) === 1) {
            return true;
        }

        if ($this->canAccessBorrowing()) {
            foreach (['/borrowing', '/maintenance', '/history'] as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                    return true;
                }
            }
        }

        return false;
    }
}
