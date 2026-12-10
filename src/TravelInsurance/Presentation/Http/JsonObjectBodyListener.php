<?php

declare(strict_types=1);

namespace App\TravelInsurance\Presentation\Http;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Rejects JSON bodies that are well-formed but not an object (`[]`, `"x"`, `1`).
 * The serializer decodes `[]` and `{}` to the same empty PHP array, so this
 * cannot be told apart after #[MapRequestPayload] has decoded the payload.
 * Malformed JSON and empty bodies are left to #[MapRequestPayload].
 */
#[AsEventListener(event: KernelEvents::REQUEST)]
final readonly class JsonObjectBodyListener
{
    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if ('json' !== $request->getContentTypeFormat()) {
            return;
        }

        $content = $request->getContent();
        if ('' === trim($content)) {
            return;
        }

        try {
            $decoded = json_decode($content, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return;
        }

        if (!$decoded instanceof \stdClass) {
            throw new BadRequestHttpException('Request body must be a JSON object.');
        }
    }
}
