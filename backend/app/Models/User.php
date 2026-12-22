<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    public $timestamps = false;

    protected $authPasswordName = 'password_hash';

    protected $hidden = ['password_hash'];

    private array $roleCodes = [];

    public function canManageEquipment(): bool
    {
        return $this->is_active && $this->roleCode() === 'staff';
    }

    public function canAccessBorrowing(): bool
    {
        return $this->is_active && in_array($this->roleCode(), ['staff', 'borrower'], true);
    }

    private function roleCode(): ?string
    {
        return $this->roleCodes[$this->role_id] ??= DB::table('roles')->where('id', $this->role_id)->value('code');
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim((string) $this->full_name)) ?: [];
        if (count($parts) === 1 && $parts[0] !== '') {
            return mb_strtoupper(mb_substr($parts[0], 0, 2, 'UTF-8'), 'UTF-8');
        }
        if (count($parts) > 1) {
            return mb_strtoupper(mb_substr($parts[count($parts) - 2], 0, 1, 'UTF-8').mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8'), 'UTF-8');
        }
        return '';
    }

    public function homePath(): string
    {
        return $this->canManageEquipment() ? '/dashboard' : '/muon-thiet-bi';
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
        if (in_array($path, ['/', '/login', '/logout'], true)) {
            return false;
        }

        if ($this->canManageEquipment()) {
            if ($this->isPersonalPortalPath($path)) {
                return true;
            }
            foreach (['/dashboard', '/accounts', '/schedule', '/equipment', '/inventory', '/inventory-sessions', '/qr', '/borrowing', '/maintenance', '/history'] as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                    return true;
                }
            }
            return false;
        }

        if (!$this->canAccessBorrowing()) {
            return false;
        }

        if ($this->isPersonalPortalPath($path)) {
            return true;
        }

        if (in_array($path, [
            '/muon-thiet-bi',
            '/borrowing',
            '/borrowing/create',
            '/maintenance',
            '/maintenance/reports/create',
            '/history',
            '/history/export',
        ], true)) {
            return true;
        }

        if (preg_match('#^/borrowing/(\d+)(?:/return|/edit)?$#', $path, $matches) === 1) {
            return DB::table('borrow_requests')
                ->where('id', (int) $matches[1])
                ->where('borrower_id', $this->id)
                ->exists();
        }

        if (preg_match('#^/maintenance/reports/(\d+)$#', $path, $matches) === 1) {
            return DB::table('damage_reports')
                ->where('id', (int) $matches[1])
                ->where('reporter_id', $this->id)
                ->exists();
        }

        return false;
    }

    private function isPersonalPortalPath(string $path): bool
    {
        if (in_array($path, [
            '/tai-khoan',
            '/muon-thiet-bi',
            '/muon-thiet-bi/phieu',
            '/muon-thiet-bi/phieu/tao',
            '/muon-thiet-bi/mo-lai',
            '/muon-thiet-bi/bao-hong',
            '/muon-thiet-bi/bao-hong/tao',
        ], true)) {
            return true;
        }

        if (preg_match('#^/muon-thiet-bi/thiet-bi/\d+$#', $path) === 1) {
            return true;
        }

        if (preg_match('#^/muon-thiet-bi/phieu/(\d+)(?:/tra|/sua)?$#', $path, $matches) === 1) {
            return DB::table('borrow_requests')
                ->where('id', (int) $matches[1])
                ->where('borrower_id', $this->id)
                ->exists();
        }

        if (preg_match('#^/muon-thiet-bi/bao-hong/(\d+)$#', $path, $matches) === 1) {
            return DB::table('damage_reports')
                ->where('id', (int) $matches[1])
                ->where('reporter_id', $this->id)
                ->exists();
        }

        return false;
    }
}
