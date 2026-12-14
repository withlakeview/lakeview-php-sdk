<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\TeamEmbedOriginsData;
use Lakeview\Sdk\Data\TeamOverageBudgetData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\Team\AddTeamEmbedOriginRequest;
use Lakeview\Sdk\Requests\Team\UpdateTeamOverageBudgetRequest;
use Lakeview\Sdk\Resources\Generated\TeamMethods;
use Saloon\Http\BaseResource;

class TeamResource extends BaseResource
{
    use SendsTypedRequests;
    use TeamMethods;

    /**
     * The budget is in whole cents, so 25_000 is 250.00; `null` removes it.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function updateOverageBudgetCents(?int $budgetCents): TeamOverageBudgetData
    {
        return $this->sendFor(
            new UpdateTeamOverageBudgetRequest(['budget_cents' => $budgetCents]));
    }

    /**
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function addEmbedOrigin(string $origin): TeamEmbedOriginsData
    {
        return $this->sendFor(new AddTeamEmbedOriginRequest(['origin' => $origin]));
    }
}
