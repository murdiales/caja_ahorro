<?php

namespace App\Controller;

use App\Service\IntelligentReport\IntelligentReportService;
use App\Service\IntelligentReport\QuestionBankService;
use App\Service\IntelligentReport\MemberReportService;
use App\Service\IntelligentReport\TransactionReportService;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class IntelligentReportController extends AbstractController
{
    #[Route('/informes-inteligentes', name: 'app_intelligent_reports', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        IntelligentReportService $motor,
        QuestionBankService $banco,
        MemberReportService $socios,
        TransactionReportService $movimientos
    ): Response {

        $roles = $this->getUser()?->getRoles() ?? [];

        if (!array_intersect(['ROLE_ADMIN', 'ROLE_MASTER'], $roles)) {
            throw $this->createAccessDeniedException();
        }

        $pregunta = '';
        $resultado = null;
        $mensaje = null;
        $categoria = 'General';

        if ($request->isMethod('POST')) {

            if (!$this->isCsrfTokenValid(
                'intelligent_report',
                (string)$request->request->get('_token', '')
            )) {
                throw $this->createAccessDeniedException();
            }

            $pregunta = trim((string)$request->request->get('pregunta', ''));
            $categoria = (string)$request->request->get('categoria', 'General');
            $accion = (string)$request->request->get('accion', 'consultar');

            if ($accion === 'eliminar') {

                $id = (int)$request->request->get('pregunta_id', 0);

                if (!$this->isCsrfTokenValid(
                    'delete_question_' . $id,
                    (string)$request->request->get('_delete_token', '')
                )) {
                    throw $this->createAccessDeniedException(
                        'Token de eliminación inválido.'
                    );
                }

                if ($id > 0 && $banco->eliminar($id)) {
                    $mensaje = [
                        'ok' => true,
                        'mensaje' => 'Pregunta eliminada correctamente.'
                    ];
                } else {
                    $mensaje = [
                        'ok' => false,
                        'mensaje' => 'No fue posible eliminar la pregunta.'
                    ];
                }

                $pregunta = '';

            } elseif ($accion === 'guardar') {
                $mensaje = $banco->guardar($pregunta, $categoria);
            } elseif ($accion === 'consultar') {
                $socioId = (int) $request->request->get('socio_id', 0);

                $texto = mb_strtolower($pregunta);

                if (
                    (
                        str_contains($texto, 'movimientos') ||
                        str_contains($texto, 'transacciones')
                    )
                    &&
                    (
                        str_contains($texto, 'socio') ||
                        str_contains($texto, 'cuenta del socio')
                    )
                ) {
                    if ($socioId <= 0) {
                        $resultado = [
                            'titulo' => 'Seleccione un socio',
                            'mensaje' => 'Debe seleccionar un socio para consultar sus movimientos.'
                        ];
                    } elseif (!$socios->obtenerSocio($socioId)) {
                        $resultado = [
                            'titulo' => 'Socio no encontrado',
                            'mensaje' => 'El socio seleccionado no tiene una cuenta registrada.'
                        ];
                    } else {
                        $resultado = $movimientos->movimientosPorSocio($socioId);

                        $socio = $socios->obtenerSocio($socioId);

                        if ($socio) {
                            $resultado['titulo'] =
                                'Movimientos financieros de ' .
                                $socio['nombre'];
                        }
                    }
                } else {
                    $resultado = $motor->consultar($pregunta);
                }
            }
        }

        return $this->render('intelligent_report/index.html.twig', [
            'pregunta' => $pregunta,
            'resultado' => $resultado,
            'mensaje' => $mensaje,
            'categoria' => $categoria,
            'preguntasBanco' => $banco->listar(),
            'sociosDisponibles' => $socios->listarSocios(),
            'fechaInforme' => new \DateTimeImmutable()
        ]);
    }
}
