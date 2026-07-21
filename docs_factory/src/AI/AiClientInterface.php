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

    public function resolveEffectiveModel(): string;
}
