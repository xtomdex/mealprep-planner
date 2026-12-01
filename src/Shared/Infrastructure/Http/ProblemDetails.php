<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

/**
 * One error answer in the format of RFC 9457 (application/problem+json).
 *
 * `type` identifies the class of problem and is what a client switches on;
 * `title` is fixed per type; `detail` explains this occurrence. Everything a
 * client may need beyond that (an invariant code, the field, the missing
 * resource) goes into extension members, which RFC 9457 puts next to the
 * standard ones at the top level of the object.
 *
 * Types are relative URIs (/problems/<slug>): the demo has no public domain
 * to point at, and RFC 9457 allows a relative reference.
 */
final readonly class ProblemDetails
{
    /**
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public string $type,
        public string $title,
        public int $status,
        public string $detail,
        public array $extensions = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        // `+` keeps the left-hand keys: an extension can never replace a
        // standard member, so the status in the body always matches the
        // response's.
        return [
            'type' => $this->type,
            'title' => $this->title,
            'status' => $this->status,
            'detail' => $this->detail,
        ] + $this->extensions;
    }
}
