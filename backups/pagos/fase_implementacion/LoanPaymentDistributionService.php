<?php

namespace App\Service\Loan;

use App\Repository\LoanInstallmentRepository;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

class LoanPaymentDistributionService
{
    public function __construct(
        private LoanInstallmentRepository $loanInstallmentRepository
    ) {
    }

    /**
     * Distribuye un pago entre todas las cuotas pendientes.
     *
     * No ejecuta flush ni administra transacciones.
     * La persistencia corresponde al servicio principal.
     */
    public function distribute(int $loanId, float $amount): array
    {
        if ($loanId <= 0) {
            throw new InvalidArgumentException('Identificador de préstamo inválido.');
        }

        if (!is_finite($amount) || $amount <= 0) {
            throw new InvalidArgumentException('El pago debe ser mayor que cero.');
        }

        $receivedCents = $this->toCents(
            number_format($amount, 2, '.', '')
        );

        $installments = $this->loanInstallmentRepository
            ->findAllPendingInstallments($loanId);

        if (!$installments) {
            throw new RuntimeException('No existen cuotas pendientes.');
        }

        // FASE 1: validar todas las cuotas sin modificarlas.
        $validated = [];
        $totalPendingCents = 0;

        foreach ($installments as $installment) {
            $installmentCents = $this->toCents(
                $installment->getInstallmentAmount()
            );
            $paidCents = $this->toCents($installment->getPaidAmount());
            $pendingCents = $installmentCents - $paidCents;

            if ($pendingCents < 0) {
                throw new RuntimeException(
                    'Una cuota tiene un pago superior a su importe.'
                );
            }

            if ($pendingCents === 0) {
                continue;
            }

            $validated[] = [
                'entity' => $installment,
                'installmentCents' => $installmentCents,
                'paidCents' => $paidCents,
                'pendingCents' => $pendingCents,
            ];

            $totalPendingCents += $pendingCents;
        }

        if ($receivedCents > $totalPendingCents) {
            throw new InvalidArgumentException(
                'El pago supera la deuda pendiente.'
            );
        }

        // FASE 2: modificar cuotas solo después de validar todo.
        $remainingCents = $receivedCents;
        $distributedCents = 0;
        $updatedInstallments = 0;
        $allocations = [];

        foreach ($validated as $item) {
            if ($remainingCents <= 0) {
                break;
            }

            $installment = $item['entity'];
            $appliedCents = min($remainingCents, $item['pendingCents']);
            $newPaidCents = $item['paidCents'] + $appliedCents;

            $installment->setPaidAmount(
                number_format($newPaidCents / 100, 2, '.', '')
            );

            if ($newPaidCents >= $item['installmentCents']) {
                $installment->setStatus('PAGADO');
                $installment->setPaidAt(new DateTimeImmutable());
            } else {
                $installment->setStatus('PARCIAL');
            }

            $remainingCents -= $appliedCents;
            $distributedCents += $appliedCents;
            $updatedInstallments++;

            $allocations[] = [
                'installmentId' => $installment->getId(),
                'amount' => number_format($appliedCents / 100, 2, '.', ''),
                'status' => $installment->getStatus(),
            ];
        }

        $surplusCents = $receivedCents - $distributedCents;

        return [
            'loanId' => $loanId,
            'received' => number_format($receivedCents / 100, 2, '.', ''),
            'distributed' => number_format($distributedCents / 100, 2, '.', ''),
            'surplus' => number_format($surplusCents / 100, 2, '.', ''),
            'updatedInstallments' => $updatedInstallments,
            'allocations' => $allocations,
        ];
    }

    private function toCents(?string $value): int
    {
        $value = trim($value ?? '');

        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
            throw new RuntimeException(
                'Se encontró un importe monetario inválido: ' . $value
            );
        }

        [$units, $decimals] = array_pad(
            explode('.', $value, 2),
            2,
            ''
        );

        return ((int) $units * 100)
            + (int) str_pad($decimals, 2, '0');
    }
}
