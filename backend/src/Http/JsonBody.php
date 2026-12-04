<?php

namespace App\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Typed access to a JSON request body. */
final class JsonBody
{
    private function __construct(private readonly array $data)
    {
    }

    public static function from(Request $request): self
    {
        $content = $request->getContent();
        if ($content === '') {
            return new self([]);
        }
        try {
            $data = json_decode($content, true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new BadRequestHttpException('Request body is not valid JSON.');
        }
        if (!\is_array($data)) {
            throw new BadRequestHttpException('Request body must be a JSON object.');
        }

        return new self($data);
    }

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->data);
    }

    public function string(string $key, bool $required = true, int $max = 255): ?string
    {
        $value = $this->data[$key] ?? null;
        if ($value === null || (\is_string($value) && trim($value) === '')) {
            if ($required) {
                throw new UnprocessableEntityHttpException(sprintf('"%s" is required.', $key));
            }

            return null;
        }
        if (!\is_string($value) && !\is_int($value)) {
            throw new UnprocessableEntityHttpException(sprintf('"%s" must be text.', $key));
        }
        $value = trim((string) $value);
        if (mb_strlen($value) > $max) {
            throw new UnprocessableEntityHttpException(sprintf('"%s" is limited to %d characters.', $key, $max));
        }

        return $value;
    }

    public function int(string $key, bool $required = true): ?int
    {
        $value = $this->data[$key] ?? null;
        if ($value === null || $value === '') {
            if ($required) {
                throw new UnprocessableEntityHttpException(sprintf('"%s" is required.', $key));
            }

            return null;
        }
        if (filter_var($value, \FILTER_VALIDATE_INT) === false) {
            throw new UnprocessableEntityHttpException(sprintf('"%s" must be a number.', $key));
        }

        return (int) $value;
    }

    /** @return list<int> A missing key or null gives an empty list. */
    public function intList(string $key): array
    {
        $value = $this->data[$key] ?? null;
        if ($value === null) {
            return [];
        }
        if (!\is_array($value)) {
            throw new UnprocessableEntityHttpException(sprintf('"%s" must be a list of numbers.', $key));
        }
        $out = [];
        foreach ($value as $item) {
            if (filter_var($item, \FILTER_VALIDATE_INT) === false) {
                throw new UnprocessableEntityHttpException(sprintf('"%s" must be a list of numbers.', $key));
            }
            $out[] = (int) $item;
        }

        return $out;
    }

    public function bool(string $key, bool $default): bool
    {
        $value = $this->data[$key] ?? null;

        return \is_bool($value) ? $value : $default;
    }
}
