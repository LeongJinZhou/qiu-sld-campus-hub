<?php

namespace App\Services\Directory;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use JsonException;

/**
 * Reads the QIU Directory Hub through this app's secret link (hub docs/CONNECT.md). The key goes in the
 * Authorization header to `<hub>/feed`, never in a URL, so it stays out of access logs. Messages are safe to show.
 */
class DirectoryClient
{
    private const LINK = '#^(https?://[^\s?\#]+)/feed/(qk_[A-Za-z0-9_-]{16,})$#';

    public function __construct(private readonly ?string $link) {}

    public static function fromConfig(): self
    {
        return new self(config('services.directory.link'));
    }

    public function configured(): bool
    {
        return $this->parse() !== null;
    }

    /**
     * @return array{students: list<array<string, mixed>>, staff: list<array<string, mixed>>}
     *
     * @throws DirectoryError
     */
    public function fetch(): array
    {
        $link = $this->parse() ?? throw new DirectoryError('The directory link is not set or not valid (DIRECTORY_LINK).');
        try {
            $response = Http::withToken($link['key'])->acceptJson()->timeout(120)->connectTimeout(10)->get($link['base'].'/feed');
        } catch (ConnectionException) {
            throw new DirectoryError('The directory could not be reached. Try again later.');
        }

        match (true) {
            $response->status() === 404 => throw new DirectoryError('The directory refused the link: it was deleted or is wrong. Make a new one in the hub.'),
            $response->status() === 429 => throw new DirectoryError('The directory is busy. Try again in a minute.'),
            ! $response->successful() => throw new DirectoryError("The directory answered with an error (HTTP {$response->status()})."),
            default => null,
        };

        try {
            $data = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DirectoryError('The directory answer was cut off or broken. Nothing was changed.');
        }
        if (! is_array($data) || ! array_is_list($data['students'] ?? null) || ! array_is_list($data['staff'] ?? null)) {
            throw new DirectoryError('The directory answer is not in the expected shape. Nothing was changed.');
        }

        return ['students' => $data['students'], 'staff' => $data['staff']];
    }

    /** @return array{base: string, key: string}|null https only, except a local hub for development. */
    private function parse(): ?array
    {
        if (! is_string($this->link) || ! preg_match(self::LINK, trim($this->link), $m)) {
            return null;
        }
        $host = parse_url($m[1], PHP_URL_HOST);
        if (str_starts_with($m[1], 'http://') && ! in_array($host, ['127.0.0.1', 'localhost'], true)) {
            return null;
        }

        return ['base' => $m[1], 'key' => $m[2]];
    }
}
