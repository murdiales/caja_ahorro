<?php

namespace App\Service;

use App\Entity\Account;
use App\Entity\Transaction;
use App\Service\Loan\LoanPaymentDistributionService;
use App\Repository\LoanRepository;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
class TransactionService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoanRepository $loanRepository,
        private LoanPaymentDistributionService $loanPaymentDistributionService
    )
    {
    }

    /**
     * Registra un Depósito en la Cuenta
     */
    public function deposit(Account $account, float $amount, ?string $description = null, ?\DateTimeInterface $transactionDate = null, ?int $loanId = null): Transaction
    {
        if ($amount <= 0) {
            throw new Exception('El monto a depositar debe ser mayor a cero.');
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            
        if (
            $description === '301-Pago cuota préstamo'
            && $loanId
        ) {
            $loan = $this->loanRepository->find((int) $loanId);

            if (!$loan) {
                throw new \RuntimeException(
                    'No existe el préstamo ID ' . $loanId
                );
            }

            $this->entityManager->lock(
                $loan,
                \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE
            );

            if (
                !$loan->getAccount()
                || (int) $loan->getAccount()->getId()
                    !== (int) $account->getId()
            ) {
                throw new \RuntimeException(
                    'El préstamo no pertenece a la cuenta seleccionada.'
                );
            }

            $this->loanPaymentDistributionService->distribute(
                (int) $loanId,
                $amount
            );
        }

        $newBalance = (float) $account->getCurrentBalance() + $amount;
            $account->setCurrentBalance((string) $newBalance);

            if (!$transactionDate) {$transactionDate = new \DateTime();
            }

            $effectiveDate = new \DateTime($transactionDate->format('Y-m') . '-28'
            );

            $transaction = new Transaction();
            $transaction->setAccount($account);
            $transaction->setType('DEPOSIT');
            $transaction->setAmount((string) $amount);
            $transaction->setDescription($description ?? 'Depósito a cuenta');

            $transaction->setTransactionDate($transactionDate
            );

            $transaction->setEffectiveDate($effectiveDate
            );

            $this->entityManager->persist($transaction);
            $this->entityManager->flush();
            $connection->commit();

            return $transaction;
        } catch (\Throwable $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Registra un Retiro de la Cuenta
     */
    public function withdraw(Account $account, float $amount, ?string $description = null): Transaction
    {
        if ($amount <= 0) {
            throw new Exception('El monto a retirar debe ser mayor a cero.');
        }

        $currentBalance = (float) $account->getCurrentBalance();
        if ($amount > $currentBalance) {
            throw new Exception('Saldo insuficiente para realizar el retiro.');
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $newBalance = $currentBalance - $amount;
            $account->setCurrentBalance((string) $newBalance);

            $transaction = new Transaction();
            $transaction->setAccount($account);
            $transaction->setType('WITHDRAWAL');
            $transaction->setAmount((string) $amount);
            $transaction->setDescription($description ?? 'Retiro de cuenta');

            $this->entityManager->persist($transaction);
            $this->entityManager->flush();
            $connection->commit();

            return $transaction;
        } catch (\Throwable $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
    }
}
