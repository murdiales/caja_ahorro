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
            throw new InvalidArgumentException(
                'El identificador del préstamo no es válido.'
            );
        }

        if (!is_finite($amount) || $amount <= 0) {
            throw new InvalidArgumentException(
                'El pago debe ser mayor que cero.'
            );
        }

        $remainingCents = $this->toCents(
            number_format($amount, 2, '.', '')
        );

        if ($remainingCents <= 0) {
            throw new InvalidArgumentException(
                'El pago debe ser mayor que cero.'
            );
        }

        $installments = $this->loanInstallmentRepository
            ->findAllPendingInstallments($loanId);

        if (!$installments) {
            throw new RuntimeException(
                'No existen cuotas pendientes para este préstamo.'
            );
        }

        $distributedCents = 0;
        $updatedInstallments = 0;
        $allocations = [];

        foreach ($installments as $installment) {
            if ($remainingCents <= 0) {
                break;
            }

            $installmentCents = $this->toCents(
                $installment->getInstallmentAmount()
            );

            $paidCents = $this->toCents(
                $installment->getPaidAmount()
            );

            $pendingCents = $installmentCents - $paidCents;

            if ($pendingCents < 0) {
                throw new RuntimeException(
                    'Una cuota tiene un pago superior a su importe.'
                );
            }

            if ($pendingCents === 0) {
                continue;
            }

            $appliedCents = min(
                $remainingCents,
                $pendingCents
            );

            $newPaidCents = $paidCents + $appliedCents;

            $installment->setPaidAmount(
                number_format($newPaidCents / 100, 2, '.', '')
            );

            if ($newPaidCents >= $installmentCents) {
                $installment->setStatus('PAGADO');
                $installment->setPaidAt(
                    new DateTimeImmutable()
                );
            } else {
                $installment->setStatus('PARCIAL');
            }

            $remainingCents -= $appliedCents;
            $distributedCents += $appliedCents;
            $updatedInstallments++;

            $allocations[] = [
                'installmentId' => $installment->getId(),
                'amount' => number_format(
                    $appliedCents / 100,
                    2,
                    '.',
                    ''
                ),
                'status' => $installment->getStatus(),
            ];
        }

        return [
            'loanId' => $loanId,
            'received' => number_format(
                $this->toCents(number_format($amount, 2, '.', '')) / 100,
                2,
                '.',
                ''
            ),
            'distributed' => number_format(
                $distributedCents / 100,
                2,
                '.',
                ''
            ),
            'surplus' => number_format(
                $remainingCents / 100,
                2,
                '.',
                ''
            ),
            'updatedInstallments' => $updatedInstallments,
            'allocations' => $allocations,
        ];
    }

    /**
     * Convierte importes decimales a centavos sin cálculos flotantes.
     */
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
