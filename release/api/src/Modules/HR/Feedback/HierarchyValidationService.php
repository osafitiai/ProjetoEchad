<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Feedback;

use Echad\Core\Database;
use PDO;
use RuntimeException;

final class HierarchyValidationService
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function getEligibleRecipients(string $tenantId, string $employeeId): array
    {
        $meStmt = $this->pdo->prepare(
            "SELECT id, company_id, department_id, manager_employee_id
             FROM employees
             WHERE id = :id AND tenant_id = :t AND status = 'ativo'
             LIMIT 1"
        );
        $meStmt->execute(['id' => $employeeId, 't' => $tenantId]);
        $me = $meStmt->fetch();
        if (!$me) {
            return [];
        }

        $recipients = [];

        // 1. Gestor direto (mesma empresa/departamento)
        if (!empty($me['manager_employee_id'])) {
            $mgrStmt = $this->pdo->prepare(
                "SELECT id, full_name, role_title, company_id, department_id
                 FROM employees
                 WHERE id = :mid AND tenant_id = :t AND status = 'ativo'
                   AND company_id = :cid AND department_id = :did
                 LIMIT 1"
            );
            $mgrStmt->execute([
                'mid' => $me['manager_employee_id'],
                't' => $tenantId,
                'cid' => $me['company_id'],
                'did' => $me['department_id'],
            ]);
            $mgr = $mgrStmt->fetch();
            if ($mgr) {
                $mgr['direction'] = FeedbackDirection::SUBORDINADO_PARA_GESTOR->value;
                $recipients[] = $mgr;
            }
        }

        // 2. Subordinados diretos (mesma empresa/departamento)
        $subStmt = $this->pdo->prepare(
            "SELECT id, full_name, role_title, company_id, department_id
             FROM employees
             WHERE manager_employee_id = :eid AND tenant_id = :t AND status = 'ativo'
               AND company_id = :cid AND department_id = :did
             ORDER BY full_name ASC"
        );
        $subStmt->execute([
            'eid' => $employeeId,
            't' => $tenantId,
            'cid' => $me['company_id'],
            'did' => $me['department_id'],
        ]);
        foreach ($subStmt->fetchAll() as $sub) {
            $sub['direction'] = FeedbackDirection::GESTOR_PARA_SUBORDINADO->value;
            $recipients[] = $sub;
        }

        return $recipients;
    }

    /**
     * @return array{direction: string, company_id: string, department_id: string}
     */
    public function assertValidHierarchy(string $tenantId, string $senderEmployeeId, string $recipientEmployeeId): array
    {
        if ($senderEmployeeId === $recipientEmployeeId) {
            throw new RuntimeException('Não é permitido enviar feedback para si mesmo.', 403);
        }

        $eligible = $this->getEligibleRecipients($tenantId, $senderEmployeeId);
        foreach ($eligible as $rec) {
            if ((string) $rec['id'] === $recipientEmployeeId) {
                return [
                    'direction' => (string) $rec['direction'],
                    'company_id' => (string) $rec['company_id'],
                    'department_id' => (string) $rec['department_id'],
                ];
            }
        }

        throw new RuntimeException(
            'Bloqueio hierárquico: feedback permitido apenas entre Gestor Direto e Subordinado Direto da mesma empresa e setor.',
            403
        );
    }
}
