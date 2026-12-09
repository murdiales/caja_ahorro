<?php

namespace App\Controller;

use App\Repository\AccountRepository;
use App\Service\LoanRequestService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/loan/historical')]
class HistoricalLoanController extends AbstractController
{
    #[Route('/new', name: 'historical_loan_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        AccountRepository $accountRepository,
        LoanRequestService $loanRequestService,
        EntityManagerInterface $entityManager
    ): Response {

        $accounts = $accountRepository->findAll();

        if ($request->isMethod('POST')) {

            $accountId = (int) $request->request->get('account_id');

            $amount = (float) $request->request->get('amount');

            $termMonths = (int) $request->request->get('termMonths');

            $interestRate = (float) $request->request->get('interestRate');

            $disbursementDate = new \DateTimeImmutable(
                $request->request->get('disbursementDate')
            );

            $firstDueDate = new \DateTimeImmutable(
                $request->request->get('firstDueDate')
            );

            $paidInstallmentsRaw =
                trim(
                    $request->request->get(
                        'paidInstallments',
                        ''
                    )
                );

            $account =
                $accountRepository->find(
                    $accountId
                );

            if (!$account) {

                $this->addFlash(
                    'danger',
                    'Cuenta no encontrada.'
                );

                return $this->redirectToRoute(
                    'historical_loan_new'
                );
            }

            $loan =
                $loanRequestService->create(
                    $account,
                    $amount,
                    $termMonths,
                    $interestRate,
                    $firstDueDate
                );

            $loan->setStatus('APROBADO');

            $loan->setRequestDate(
                $disbursementDate
            );

            $loan->setApprovalDate(
                $disbursementDate
            );

            $loan->setDisbursementDate(
                $disbursementDate
            );

            if ($paidInstallmentsRaw !== '') {

                $paidInstallments = [];

                foreach (
                    preg_split(
                        '/\r\n|\r|\n/',
                        $paidInstallmentsRaw
                    ) as $line
                ) {

                    $line = trim($line);

                    if ($line === '') {
                        continue;
                    }

                    $parts =
                        explode(
                            '-',
                            $line,
                            2
                        );

                    if (
                        count($parts) !== 2
                    ) {
                        continue;
                    }

                    $installmentNumber =
                        (int) trim(
                            $parts[0]
                        );

                    $paymentDate =
                        trim(
                            $parts[1]
                        );

                    $paidInstallments[
                        $installmentNumber
                    ] = $paymentDate;
                }

                foreach (
                    $loan->getInstallments()
                    as $installment
                ) {

                    $number =
                        $installment
                            ->getInstallmentNumber();

                    if (
                        isset(
                            $paidInstallments[
                                $number
                            ]
                        )
                    ) {

                        $installment->setStatus(
                            'PAGADO'
                        );

                        $installment->setPaidAmount(
                            $installment
                                ->getInstallmentAmount()
                        );

                        $installment->setPaidAt(
                            new \DateTimeImmutable(
                                $paidInstallments[
                                    $number
                                ]
                            )
                        );
                    }
                }
            }

            $entityManager->flush();

            $this->addFlash(
                'success',
                sprintf(
                    'Préstamo histórico %s registrado correctamente.',
                    $loan->getNumber()
                )
            );

            return $this->redirectToRoute(
                'loan_detail',
                [
                    'id' => $loan->getId()
                ]
            );
        }

        return $this->render(
            'loan/historical_new.html.twig',
            [
                'accounts' => $accounts
            ]
        );
    }
}
