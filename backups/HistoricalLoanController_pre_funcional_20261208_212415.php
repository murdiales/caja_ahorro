<?php

namespace App\Controller;

use App\Repository\AccountRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/loan/historical')]
class HistoricalLoanController extends AbstractController
{
    #[Route('/new', name: 'historical_loan_new', methods: ['GET','POST'])]
    public function new(
        Request $request,
        AccountRepository $accountRepository
    ): Response {

        $accounts = $accountRepository->findAll();

        return $this->render(
            'loan/historical_new.html.twig',
            [
                'accounts' => $accounts
            ]
        );
    }
}
