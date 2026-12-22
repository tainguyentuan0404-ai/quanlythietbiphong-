<?php

namespace App\Support;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EquipmentImporter
{
    public const COLUMNS = ['ten', 'nhom', 'thong_so', 'phong', 'vi_tri', 'so_luong'];
    public const MAX_ROWS = 500;
    private const MAX_PROBLEMS = 50;

    public static function import(string $text, int $actorId): int
    {
        $rows = self::parse($text);
        $codes = self::codes($rows);

        try {
            return DB::transaction(function () use ($rows, $codes, $actorId): int {
                if (self::alreadyImported($codes)) {
                    return 0;
                }
                $ready = self::resolve($rows);
                foreach ($ready as $index => $row) {
                    if (EquipmentCreator::nameTaken($row['fields']['name'])) {
                        self::fail(["Dòng {$row['line']}: đã có loại thiết bị cùng tên."]);
                    }
                    EquipmentCreator::create($row['fields'], $codes[$index], $row['location_id'], $row['quantity'], $actorId);
                }

                return count($ready);
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if (self::alreadyImported($codes)) {
                return 0;
            }
            throw $e;
        }
    }

    private static function parse(string $text): array
    {
        $text = preg_replace('/\A\xEF\xBB\xBF/', '', $text);
        if (!mb_check_encoding($text, 'UTF-8')) {
            self::fail(['Tệp cần lưu dạng CSV UTF-8.']);
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if (trim($text) === '') {
            self::fail(['Dán danh sách hoặc chọn tệp CSV.']);
        }

        $firstLine = strtok(ltrim($text), "\n");
        $counts = array_map(fn ($separator) => substr_count($firstLine, $separator), [',' => ',', ';' => ';', "\t" => "\t"]);
        $separator = (string) array_search(max($counts), $counts, true);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $header = null;
        $rows = [];
        $line = 1;
        $offset = 0;
        while (($cells = fgetcsv($stream, null, $separator, '"', '')) !== false) {
            $start = $line;
            $end = ftell($stream);
            $line += substr_count(substr($text, $offset, $end - $offset), "\n");
            $offset = $end;
            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            if ($header === null) {
                $header = array_flip(array_map('mb_strtolower', $cells));
                $missing = array_diff(self::COLUMNS, array_keys($header));
                if ($missing !== []) {
                    self::fail(['Dòng tiêu đề thiếu cột: '.implode(', ', $missing).'.']);
                }
                continue;
            }
            $row = ['line' => $start];
            foreach (self::COLUMNS as $column) {
                $row[$column] = $cells[$header[$column]] ?? '';
            }
            $rows[] = $row;
            if (count($rows) > self::MAX_ROWS) {
                self::fail(['Mỗi lượt tối đa '.self::MAX_ROWS.' thiết bị.']);
            }
        }
        fclose($stream);
        if ($rows === []) {
            self::fail(['Danh sách chưa có thiết bị nào.']);
        }

        return $rows;
    }

    private static function resolve(array $rows): array
    {
        $places = DB::table('locations as l')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->sharedLock()
            ->get(['l.id', 'l.code', 'l.name', 'l.room_id', 'r.code as room_code', 'r.name as room_name']);
        $categories = DB::table('equipment_categories')->where('is_active', true)->sharedLock()->get(['id', 'name'])
            ->mapWithKeys(fn ($category) => [mb_strtolower($category->name) => $category->id]);

        $ready = [];
        $problems = [];
        $seen = [];
        foreach ($rows as $row) {
            $line = $row['line'];
            $found = [];
            $key = mb_strtolower($row['ten']);
            if ($row['ten'] === '') {
                $found[] = 'thiếu tên thiết bị.';
            } elseif (mb_strlen($row['ten']) > 255) {
                $found[] = 'tên thiết bị tối đa 255 ký tự.';
            } elseif (isset($seen[$key])) {
                $found[] = "trùng tên với dòng {$seen[$key]}.";
            } else {
                $seen[$key] = $line;
                if (EquipmentCreator::nameTaken($row['ten'])) {
                    $found[] = 'đã có loại thiết bị cùng tên.';
                }
            }
            if (mb_strlen($row['thong_so']) > 5000) {
                $found[] = 'thông số tối đa 5000 ký tự.';
            }
            $categoryId = $row['nhom'] === '' ? null : $categories->get(mb_strtolower($row['nhom']));
            if ($row['nhom'] !== '' && $categoryId === null) {
                $found[] = "không có nhóm \"{$row['nhom']}\" đang sử dụng.";
            }
            [$locationId, $placeProblem] = self::place($places, $row['phong'], $row['vi_tri']);
            if ($placeProblem !== null) {
                $found[] = $placeProblem;
            }
            if (preg_match('/\A\d{1,10}\z/', $row['so_luong']) !== 1 || (int) $row['so_luong'] > 4294967295) {
                $found[] = 'số lượng phải là số nguyên từ 0.';
            }

            foreach ($found as $problem) {
                $problems[] = "Dòng {$line}: {$problem}";
            }
            $ready[] = [
                'line' => $line,
                'fields' => [
                    'name' => $row['ten'],
                    'category_id' => $categoryId,
                    'specification' => $row['thong_so'] === '' ? null : $row['thong_so'],
                ],
                'location_id' => $locationId,
                'quantity' => (int) $row['so_luong'],
            ];
        }
        if ($problems !== []) {
            self::fail($problems);
        }

        return $ready;
    }

    private static function place(Collection $places, string $room, string $location): array
    {
        if ($room === '' || $location === '') {
            return [null, 'thiếu phòng hoặc vị trí.'];
        }
        $inRoom = self::match($places, $room, 'room_code', 'room_name');
        if ($inRoom->isEmpty()) {
            return [null, "không có phòng \"{$room}\" đang sử dụng."];
        }
        if ($inRoom->unique('room_id')->count() > 1) {
            return [null, "có nhiều phòng tên \"{$room}\", hãy ghi mã."];
        }
        $matches = self::match($inRoom, $location, 'code', 'name');

        return match ($matches->count()) {
            0 => [null, "không có vị trí \"{$location}\" đang sử dụng trong phòng này."],
            1 => [$matches->first()->id, null],
            default => [null, "có nhiều vị trí tên \"{$location}\", hãy ghi mã."],
        };
    }

    private static function match(Collection $places, string $value, string $codeField, string $nameField): Collection
    {
        $value = mb_strtolower($value);
        $byCode = $places->filter(fn ($place) => mb_strtolower($place->$codeField) === $value);

        return $byCode->isNotEmpty() ? $byCode : $places->filter(fn ($place) => mb_strtolower($place->$nameField) === $value);
    }

    private static function codes(array $rows): array
    {
        $digest = hash('sha256', json_encode(array_map(fn ($row) => array_diff_key($row, ['line' => 0]), $rows), JSON_THROW_ON_ERROR));

        return array_map(fn ($index) => 'TB-'.strtoupper(substr(hash('sha256', $digest.':'.$index), 0, 26)), array_keys($rows));
    }

    private static function alreadyImported(array $codes): bool
    {
        return DB::table('equipment_types')->where('code', $codes[0])->exists();
    }

    private static function fail(array $problems): never
    {
        $hidden = count($problems) - self::MAX_PROBLEMS;
        if ($hidden > 0) {
            $problems = array_slice($problems, 0, self::MAX_PROBLEMS);
            $problems[] = "Còn {$hidden} lỗi khác.";
        }

        throw ValidationException::withMessages(['import' => $problems]);
    }
}
