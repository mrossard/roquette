<?php

declare(strict_types=1);

namespace App\Service\Kev;

final readonly class KevResponse
{
    /**
     * @param array<string, array<string, mixed>> $answers
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public string $model,
        public array $answers,
        public array $raw = [],
    ) {}

    public function getChoice(string $questionId): ?string
    {
        $answer = $this->answers[$questionId] ?? null;
        if (!\is_array($answer)) {
            return null;
        }

        $choice = $answer['choice'] ?? null;

        return \is_string($choice) && $choice !== '' ? $choice : null;
    }

    public function getConfidence(string $questionId): ?float
    {
        $answer = $this->answers[$questionId] ?? null;
        if (!\is_array($answer)) {
            return null;
        }

        $conf = $answer['confidence'] ?? null;

        return is_numeric($conf) ? (float) $conf : null;
    }

    /**
     * @return array<string, float>
     */
    public function getProbabilities(string $questionId): array
    {
        $answer = $this->answers[$questionId] ?? null;
        if (!\is_array($answer)) {
            return [];
        }

        $probs = $answer['probabilities'] ?? [];
        if (!\is_array($probs)) {
            return [];
        }

        $result = [];
        foreach ($probs as $key => $val) {
            if (!is_numeric($val)) {
                continue;
            }

            $result[(string) $key] = (float) $val;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $model = \is_string($data['model'] ?? null) ? $data['model'] : '';
        $answers = \is_array($data['answers'] ?? null) ? $data['answers'] : [];

        return new self($model, $answers, $data);
    }
}
