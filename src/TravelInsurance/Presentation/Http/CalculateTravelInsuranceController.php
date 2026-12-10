<?php

declare(strict_types=1);

namespace App\TravelInsurance\Presentation\Http;

use App\TravelInsurance\Application\TravelInsuranceCalculator;
use App\TravelInsurance\Presentation\Http\Request\CalculateTravelInsuranceRequest;
use App\TravelInsurance\Presentation\Http\Response\CalculateTravelInsuranceResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class CalculateTravelInsuranceController
{
    public function __construct(
        private TravelInsuranceCalculator $calculator,
    ) {
    }

    #[Route('/api/travel-insurance/calculate', name: 'travel_insurance_calculate', methods: ['POST'])]
    public function __invoke(
        #[MapRequestPayload(acceptFormat: 'json')]
        CalculateTravelInsuranceRequest $request,
    ): JsonResponse {
        $quote = $this->calculator->calculate($request->toPolicyTerms());

        // Money and rates stay floats on the wire: 144.0, not 144.
        return new JsonResponse()
            ->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | \JSON_PRESERVE_ZERO_FRACTION)
            ->setData(CalculateTravelInsuranceResponse::fromQuote($quote));
    }
}
