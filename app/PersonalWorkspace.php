<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class PersonalWorkspace
{
    public function __construct(private readonly PDO $db) {}

    public function dispatch(string $section, ?string $id, string $method, array $actor, array $input, Http $http, string $path): never
    {
        $todo = $section === 'personal-todos';
        $table = $todo ? 'tasks_personaltodo' : 'tasks_stickynote';
        $user = $actor['id'];
        $find = fn (string $recordId) => Database::query($this->db, "SELECT * FROM {$table} WHERE id = ? AND user_id = ?", [$recordId, $user])->fetch();
        if ($id === null && $method === 'GET') {
            $order = $todo ? 'is_done, due_date IS NULL, due_date, created_at DESC' : 'created_at DESC';
            $count = (int) Database::query($this->db, "SELECT COUNT(*) FROM {$table} WHERE user_id = ?", [$user])->fetchColumn();
            $page = Page::for($count, $http, $path);
            $rows = Database::query($this->db, "SELECT * FROM {$table} WHERE user_id = ? ORDER BY {$order}"
                .$page->limit(), [$user])->fetchAll();
            Http::json($page->result(array_map(fn ($row) => $this->serialize($row, $todo), $rows)));
        }
        if ($id !== null && !$find($id)) {
            Http::json(['detail' => 'Not found.'], 404);
        }
        if ($id !== null && $method === 'GET') {
            Http::json($this->serialize($find($id), $todo));
        }
        if ($id !== null && $method === 'DELETE') {
            Database::query($this->db, "DELETE FROM {$table} WHERE id = ? AND user_id = ?", [$id, $user]);
            http_response_code(204);
            exit;
        }
        if (($id === null && $method !== 'POST') || ($id !== null && !in_array($method, ['PATCH', 'PUT'], true))) {
            Http::json(['detail' => 'Method not allowed.'], 405);
        }

        $data = $this->validate($input, $todo, $method !== 'PATCH');
        $stamp = gmdate('Y-m-d H:i:s');
        if ($id === null) {
            $id = Database::uuid();
            Database::insert($this->db, $table, ['id' => $id, 'user_id' => $user, 'created_at' => $stamp, 'updated_at' => $stamp]
                + $data + ($todo ? [] : ['title' => '', 'content' => '']));
            Http::json($this->serialize($find($id), $todo), 201);
        }
        if ($data !== []) {
            $set = implode(', ', array_map(static fn (string $column) => '`'.$column.'` = ?', array_keys($data)));
            Database::query($this->db, "UPDATE {$table} SET {$set}, updated_at = ? WHERE id = ? AND user_id = ?",
                [...array_values($data), $stamp, $id, $user]);
        }
        $record = $find($id);
        if (!$record) {
            Http::json(['detail' => 'Not found.'], 404);
        }
        Http::json($this->serialize($record, $todo));
    }

    private function validate(array $input, bool $todo, bool $required): array
    {
        $data = [];
        $errors = [];
        if ($todo) {
            if ($required || array_key_exists('text', $input)) {
                $text = $input['text'] ?? null;
                if (!is_string($text) || trim($text) === '' || mb_strlen($text) > 255) {
                    $errors['text'] = ['Enter a to-do of up to 255 characters.'];
                } else {
                    $data['text'] = trim($text);
                }
            }
            if (array_key_exists('is_done', $input)) {
                if (!in_array($input['is_done'], [true, false, 0, 1, '0', '1'], true)) {
                    $errors['is_done'] = ['The is done field must be true or false.'];
                } else {
                    $data['is_done'] = (int) $input['is_done'];
                }
            }
            if (array_key_exists('due_date', $input)) {
                $date = $input['due_date'] === '' ? null : $input['due_date'];
                $parsed = is_string($date) && !str_contains($date, "\0") ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
                if ($date !== null && (!$parsed || $parsed->format('Y-m-d') !== $date || $date < '1000-01-01')) {
                    $errors['due_date'] = ['Enter a date in YYYY-MM-DD format.'];
                } else {
                    $data['due_date'] = $date;
                }
            }
        } else {
            foreach (['title' => 100, 'content' => null, 'color' => 20] as $field => $length) {
                if (!array_key_exists($field, $input)) {
                    continue;
                }
                $value = $input[$field];
                if ($value === null && $field !== 'color') {
                    $value = '';
                }
                if (!is_string($value) || ($length !== null && mb_strlen($value) > $length)
                    || ($field === 'content' && strlen($value) > 65535)) {
                    $errors[$field] = ['Enter a valid '.$field.'.'];
                } else {
                    $data[$field] = trim($value);
                }
            }
        }
        if ($errors !== []) {
            Http::json($errors, 400);
        }

        return $data;
    }

    private function serialize(array $record, bool $todo): array
    {
        $fields = $todo
            ? ['text' => $record['text'], 'is_done' => (bool) $record['is_done'], 'due_date' => $record['due_date']]
            : array_intersect_key($record, array_flip(['title', 'content', 'color'])) + ['updated_at' => Auth::iso($record['updated_at'])];

        return ['id' => $record['id'], 'created_at' => Auth::iso($record['created_at'])] + $fields;
    }
}
