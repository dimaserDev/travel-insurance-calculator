<?php

declare(strict_types=1);

namespace App\TravelInsurance\Presentation\Http;

use App\TravelInsurance\Application\ExchangeRate\ExchangeRateUnavailableException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Renders client errors and rate outages as {"error": string, "violations": [{"field", "message"}]}.
 *
 * Any other exception is a bug (e.g. a domain invariant that validation should have
 * caught) and is left to the framework, which answers 500.
 */
final readonly class JsonExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => 'onKernelException'];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        $response = match (true) {
            $exception instanceof ExchangeRateUnavailableException => self::error(
                Response::HTTP_SERVICE_UNAVAILABLE,
                'Exchange rate is temporarily unavailable, please try again later.',
            ),
            $exception instanceof HttpExceptionInterface => self::fromHttpException($exception),
            default => null,
        };

        if (null !== $response) {
            $event->setResponse($response);
        }
    }

    private static function fromHttpException(HttpExceptionInterface $exception): JsonResponse
    {
        $status = $exception->getStatusCode();
        $previous = $exception->getPrevious();

        if ($previous instanceof ValidationFailedException) {
            $violations = array_map(
                static fn (ConstraintViolationInterface $violation): array => [
                    'field' => $violation->getPropertyPath(),
                    'message' => (string) $violation->getMessage(),
                ],
                iterator_to_array($previous->getViolations()),
            );

            return self::error($status, 'Request validation failed.', array_values($violations), $exception->getHeaders());
        }

        // Client errors explain themselves; server-side details are not exposed.
        $message = $status < Response::HTTP_INTERNAL_SERVER_ERROR
            ? $exception->getMessage()
            : Response::$statusTexts[$status] ?? 'Server error';

        return self::error($status, $message, [], $exception->getHeaders());
    }

    /**
     * @param list<array{field: string, message: string}> $violations
     * @param array<string, string>                       $headers
     */
    private static function error(int $status, string $message, array $violations = [], array $headers = []): JsonResponse
    {
        // Plain quotes and Cyrillic instead of HTML-safe unicode escapes: this is an API, not a page.
        // Messages may quote raw client input (e.g. a Host header), so invalid UTF-8 must not break encoding.
        return new JsonResponse(status: $status, headers: $headers)
            ->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE)
            ->setData(['error' => $message, 'violations' => $violations]);
    }
}
