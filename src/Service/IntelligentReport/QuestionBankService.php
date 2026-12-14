<?php

namespace App\Service\IntelligentReport;

use Doctrine\DBAL\Connection;

class QuestionBankService
{
    public function __construct(
        private Connection $connection
    ) {}

    public function listar(): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT
                id,
                question,
                category,
                report_key,
                status,
                usage_count
             FROM intelligent_report_question
             ORDER BY category ASC, question ASC"
        );
    }

    public function buscar(int $id): ?array
    {
        $resultado = $this->connection->fetchAssociative(
            "SELECT *
             FROM intelligent_report_question
             WHERE id = :id",
            ['id' => $id]
        );

        return $resultado ?: null;
    }

    public function guardar(
        string $pregunta,
        string $categoria = 'General'
    ): array {
        $pregunta = trim(preg_replace('/\s+/u', ' ', $pregunta) ?? '');

        if (mb_strlen($pregunta) < 8) {
            return [
                'ok' => false,
                'mensaje' => 'La pregunta debe tener al menos 8 caracteres.'
            ];
        }

        if (mb_strlen($pregunta) > 500) {
            return [
                'ok' => false,
                'mensaje' => 'La pregunta no puede superar los 500 caracteres.'
            ];
        }

        $normalizada = mb_strtolower($pregunta);

        $existentes = $this->connection->fetchAllAssociative(
            "SELECT id, question
             FROM intelligent_report_question"
        );

        foreach ($existentes as $existente) {
            if (
                mb_strtolower(trim($existente['question']))
                === $normalizada
            ) {
                return [
                    'ok' => false,
                    'mensaje' => 'Esta pregunta ya existe en el banco.'
                ];
            }
        }

        $categorias = [
            'Ahorros',
            'Préstamos',
            'Cuotas y cartera',
            'Depósitos y retiros',
            'Socios',
            'General'
        ];

        if (!in_array($categoria, $categorias, true)) {
            $categoria = 'General';
        }

        $ahora = date('Y-m-d H:i:s');

        $this->connection->insert(
            'intelligent_report_question',
            [
                'question' => $pregunta,
                'category' => $categoria,
                'report_key' => null,
                'status' => 'PENDIENTE',
                'usage_count' => 0,
                'created_at' => $ahora,
                'updated_at' => $ahora
            ]
        );

        return [
            'ok' => true,
            'mensaje' => 'Pregunta guardada correctamente en el banco.'
        ];
    }

    public function registrarUso(int $id): void
    {
        $this->connection->executeStatement(
            "UPDATE intelligent_report_question
             SET usage_count = usage_count + 1
             WHERE id = :id",
            ['id' => $id]
        );
    }

    public function eliminar(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        return $this->connection->delete(
            'intelligent_report_question',
            ['id' => $id]
        ) > 0;
    }

}
