<?php

namespace HOAKit\AI;

interface AiClientInterface
{
    public function getProviderName(): string;

    public function getConfiguredModel(): string;

    public function isConfigured(): bool;

    public function testConnection(): array;

    public function generateRecommendation(string $previousText, array $sourcesConsulted = [], string $topicType = 'content', int $maxTokens = 800, array $recommendationContext = []): array;

    public function createMessage(array $messages, string $system = '', int $maxTokens = 512, ?float $temperature = null): array;

    /**
     * Same as createMessage() but with server-side tools (e.g. web search) attached,
     * resolving any provider-side pause/continue cycle before returning.
     */
    public function createMessageWithTools(array $messages, string $system, int $maxTokens, array $tools, int $maxContinuations = 4): array;

    public function resolveEffectiveModel(): string;
}
