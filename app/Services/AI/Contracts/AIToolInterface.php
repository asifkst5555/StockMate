<?php

namespace App\Services\AI\Contracts;

use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;

interface AIToolInterface
{
    public function name(): string;

    public function description(): string;

    /**
     * JSON Schema describing input arguments accepted by the tool.
     *
     * @return array<string, mixed>
     */
    public function parametersSchema(): array;

    /**
     * Any-of permission names required to expose or run this tool.
     * Empty array means any store member with AI Copilot access may call it.
     *
     * @return array<int, string>
     */
    public function requiredPermissions(): array;

    public function isMutating(): bool;

    /**
     * Execute the tool deterministically inside the trusted authenticated tenant context.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO;
}
