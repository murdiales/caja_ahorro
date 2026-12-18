<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/administracion/motivos')]
#[IsGranted('ROLE_USER')]
class TransactionReasonController extends AbstractController
{
    #[Route('', name: 'app_transaction_reason_index', methods: ['GET', 'POST'])]
    public function index(Request $request, Connection $db): Response
    {
        $roles = $this->getUser()?->getRoles() ?? [];

        if (!array_intersect(['ROLE_ADMIN', 'ROLE_MASTER'], $roles)) {
            throw $this->createAccessDeniedException();
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(
                'transaction_reason',
                (string) $request->request->get('_token', '')
            )) {
                throw $this->createAccessDeniedException('Token inválido.');
            }

            $accion = (string) $request->request->get('accion', '');

            if ($accion === 'guardar') {
                $codigo = trim((string) $request->request->get('codigo', ''));
                $nombre = trim((string) $request->request->get('nombre', ''));
                $categoria = trim((string) $request->request->get('categoria', ''));
                $tipo = (string) $request->request->get('tipo', 'DEPOSIT');

                if (
                    !preg_match('/^[0-9]{1,10}$/', $codigo) ||
                    $nombre === '' ||
                    mb_strlen($nombre) > 150 ||
                    $categoria === '' ||
                    mb_strlen($categoria) > 80 ||
                    !in_array($tipo, ['DEPOSIT', 'WITHDRAWAL', 'BOTH'], true)
                ) {
                    $this->addFlash('danger', 'Datos inválidos. Revisa el formulario.');
                } else {
                    $existe = $db->fetchOne(
                        'SELECT COUNT(*) FROM transaction_reason WHERE code = :codigo',
                        ['codigo' => $codigo]
                    );

                    if ($existe) {
                        $this->addFlash('warning', 'El código ya existe.');
                    } else {
                        try {
                            $db->insert('transaction_reason', [
                                'code' => $codigo,
                                'name' => $nombre,
                                'category' => $categoria,
                                'operation_type' => $tipo,
                                'is_active' => 1
                            ]);
                            $this->addFlash('success', 'Motivo registrado correctamente.');
                        } catch (\Throwable $e) {
                            $this->addFlash('danger', 'No se pudo registrar el motivo.');
                        }
                    }
                }
            }


            if ($accion === 'eliminar') {

                $id = filter_var(
                    $request->request->get('id'),
                    FILTER_VALIDATE_INT
                );

                if ($id === false || $id <= 0) {
                    $this->addFlash('danger', 'Motivo no válido.');
                } else {

                    $motivo = $db->fetchAssociative(
                        'SELECT code, name
                         FROM transaction_reason
                         WHERE id = :id',
                        ['id' => $id]
                    );

                    if (!$motivo) {
                        $this->addFlash('warning', 'Motivo no encontrado.');
                    } else {

                        $codigo = $motivo['code'];

                        $usos = $db->fetchOne(
                            "SELECT COUNT(*)
                             FROM transaction
                             WHERE description LIKE :patron",
                            ['patron' => $codigo . '-%']
                        );

                        if ((int)$usos > 0) {
                            $this->addFlash(
                                'warning',
                                'No se puede eliminar este motivo porque tiene transacciones registradas.'
                            );
                        } else {

                            $db->delete(
                                'transaction_reason',
                                ['id' => $id]
                            );

                            $this->addFlash(
                                'success',
                                'Motivo eliminado correctamente.'
                            );
                        }
                    }
                }
            }

            if ($accion === 'editar') {
                $id = (int) $request->request->get('id', 0);
                $nombre = trim((string) $request->request->get('nombre', ''));
                $categoria = trim((string) $request->request->get('categoria', ''));
                $tipo = (string) $request->request->get('tipo', 'DEPOSIT');

                if (
                    $id <= 0 ||
                    $nombre === '' ||
                    mb_strlen($nombre) > 150 ||
                    $categoria === '' ||
                    mb_strlen($categoria) > 80 ||
                    !in_array($tipo, ['DEPOSIT', 'WITHDRAWAL', 'BOTH'], true)
                ) {
                    $this->addFlash('danger', 'Datos de edición inválidos.');
                } else {
                    $db->update(
                        'transaction_reason',
                        [
                            'name' => $nombre,
                            'category' => $categoria,
                            'operation_type' => $tipo,
                        ],
                        ['id' => $id]
                    );

                    $this->addFlash('success', 'Motivo actualizado correctamente.');
                }
            }

            if ($accion === 'estado') {
                $id = filter_var(
                    $request->request->get('id'),
                    FILTER_VALIDATE_INT
                );

                if ($id !== false && $id > 0) {
                    $db->executeStatement(
                        'UPDATE transaction_reason
                         SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END
                         WHERE id = :id',
                        ['id' => $id]
                    );
                    $this->addFlash('success', 'Estado actualizado.');
                }
            }

            return $this->redirectToRoute('app_transaction_reason_index');
        }

        $motivos = $db->fetchAllAssociative(
            'SELECT id, code, name, category, operation_type, is_active
             FROM transaction_reason
             ORDER BY CAST(code AS UNSIGNED)'
        );

        return $this->render('transaction_reason/index.html.twig', [
            'motivos' => $motivos
        ]);
    }
}
