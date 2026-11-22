<?php

namespace App\Tests\Service\Loan;

use App\Entity\LoanInstallment;
use App\Repository\LoanInstallmentRepository;
use App\Service\Loan\LoanPaymentDistributionService;
use PHPUnit\Framework\TestCase;

class LoanPaymentDistributionServiceTest extends TestCase
{
    private function createInstallment(
        int $id,
        string $amount,
        string $paid
    ): LoanInstallment {
        $installment = $this->createMock(LoanInstallment::class);

        $installment->method('getId')->willReturn($id);
        $installment->method('getInstallmentAmount')->willReturn($amount);
        $installment->method('getPaidAmount')->willReturn($paid);

        return $installment;
    }


    private function createInstallmentStub(
        int $id,
        string $amount,
        string $paid
    ): LoanInstallment {
        $installment = $this->createStub(LoanInstallment::class);

        $installment->method('getId')->willReturn($id);
        $installment->method('getInstallmentAmount')->willReturn($amount);
        $installment->method('getPaidAmount')->willReturn($paid);

        return $installment;
    }

    public function testDistributesPaymentAcrossMultipleInstallments(): void
    {
        $first = $this->createInstallment(1, '100.00', '0.00');
        $second = $this->createInstallment(2, '100.00', '0.00');
        $third = $this->createInstallment(3, '100.00', '0.00');

        $first->expects(self::once())->method('setPaidAmount')->with('100.00');
        $first->expects(self::once())->method('setStatus')->with('PAGADO');

        $second->expects(self::once())->method('setPaidAmount')->with('100.00');
        $second->expects(self::once())->method('setStatus')->with('PAGADO');

        $third->expects(self::once())->method('setPaidAmount')->with('50.00');
        $third->expects(self::once())->method('setStatus')->with('PARCIAL');

        $repository = $this->createStub(LoanInstallmentRepository::class);
        $repository->method('findAllPendingInstallments')
            ->willReturn([$first, $second, $third]);

        $service = new LoanPaymentDistributionService($repository);

        $result = $service->distribute(10, 250.00);

        self::assertSame('250.00', $result['received']);
        self::assertSame('250.00', $result['distributed']);
        self::assertSame('0.00', $result['surplus']);
        self::assertSame(3, $result['updatedInstallments']);
    }

    public function testRejectsPaymentAbovePendingDebt(): void
    {
        $first = $this->createInstallment(1, '100.00', '0.00');
        $second = $this->createInstallment(2, '100.00', '0.00');

        $first->expects(self::never())->method('setPaidAmount');
        $second->expects(self::never())->method('setPaidAmount');

        $repository = $this->createStub(LoanInstallmentRepository::class);
        $repository->method('findAllPendingInstallments')
            ->willReturn([$first, $second]);

        $service = new LoanPaymentDistributionService($repository);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('El pago supera la deuda pendiente');

        $service->distribute(10, 250.00);
    }

    public function testRejectsZeroPayment(): void
    {
        $repository = $this->createStub(LoanInstallmentRepository::class);

        $service = new LoanPaymentDistributionService($repository);

        $this->expectException(\InvalidArgumentException::class);

        $service->distribute(10, 0);
    }

    public function testCompletesInstallmentWithPreviousPayment(): void
    {
        $installment = $this->createInstallment(1, '100.00', '60.00');

        $installment->expects(self::once())
            ->method('setPaidAmount')
            ->with('100.00');

        $installment->expects(self::once())
            ->method('setStatus')
            ->with('PAGADO');

        $installment->expects(self::once())
            ->method('setPaidAt');

        $repository = $this->createStub(LoanInstallmentRepository::class);
        $repository->method('findAllPendingInstallments')
            ->willReturn([$installment]);

        $service = new LoanPaymentDistributionService($repository);
        $result = $service->distribute(10, 40.00);

        self::assertSame('40.00', $result['distributed']);
        self::assertSame('0.00', $result['surplus']);
    }

    public function testPreservesPartialPayment(): void
    {
        $installment = $this->createInstallment(1, '100.00', '20.00');

        $installment->expects(self::once())
            ->method('setPaidAmount')
            ->with('50.00');

        $installment->expects(self::once())
            ->method('setStatus')
            ->with('PARCIAL');

        $installment->expects(self::never())
            ->method('setPaidAt');

        $repository = $this->createStub(LoanInstallmentRepository::class);
        $repository->method('findAllPendingInstallments')
            ->willReturn([$installment]);

        $service = new LoanPaymentDistributionService($repository);
        $result = $service->distribute(10, 30.00);

        self::assertSame('30.00', $result['distributed']);
        self::assertSame('0.00', $result['surplus']);
    }

    public function testRejectsInvalidLoanId(): void
    {
        $repository = $this->createStub(LoanInstallmentRepository::class);
        $service = new LoanPaymentDistributionService($repository);

        $this->expectException(\InvalidArgumentException::class);
        $service->distribute(0, 100.00);
    }

    public function testRejectsInvalidMonetaryValue(): void
    {
        $repository = $this->createStub(LoanInstallmentRepository::class);
        $service = new LoanPaymentDistributionService($repository);

        $this->expectException(\InvalidArgumentException::class);
        $service->distribute(10, INF);
    }


    public function testRejectsSurplusWithoutModifyingInstallments(): void
    {
        $first = $this->createInstallment(1, '100.00', '0.00');
        $second = $this->createInstallment(2, '100.00', '0.00');

        $first->expects(self::never())->method('setPaidAmount');
        $first->expects(self::never())->method('setStatus');
        $first->expects(self::never())->method('setPaidAt');

        $second->expects(self::never())->method('setPaidAmount');
        $second->expects(self::never())->method('setStatus');
        $second->expects(self::never())->method('setPaidAt');

        $repository = $this->createStub(LoanInstallmentRepository::class);
        $repository->method('findAllPendingInstallments')
            ->willReturn([$first, $second]);

        $service = new LoanPaymentDistributionService($repository);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('El pago supera la deuda pendiente');

        $service->distribute(10, 250.00);
    }


}
