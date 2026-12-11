<?php

declare(strict_types=1);

namespace Echad\Modules\Facilities\Hard;

use Echad\Core\Database;
use PDO;

final class HardFacilitiesController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function listLocations(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $sql = 'SELECT l.*, c.trade_name AS company_name
                FROM facility_locations l
                LEFT JOIN companies c ON c.id = l.company_id AND c.tenant_id = l.tenant_id
                WHERE l.tenant_id = :t';
        $params = ['t' => $tenantId];
        if (!empty($_GET['company_id'])) {
            $sql .= ' AND (l.company_id = :c OR l.company_id IS NULL)';
            $params['c'] = (string) $_GET['company_id'];
        }
        $sql .= ' ORDER BY l.name ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createLocation(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();
        $name = trim((string) ($body['name'] ?? ''));
        if ($name === '') {
            $this->jsonError(422, 'Nome da unidade é obrigatório.');
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO facility_locations (tenant_id, company_id, name, address, city, state, total_area_sqm)
             VALUES (:t, :c, :name, :addr, :city, :st, :area)
             RETURNING id'
        );
        $stmt->execute([
            't' => $tenantId,
            'c' => $this->nullable($body['company_id'] ?? null),
            'name' => $name,
            'addr' => $this->nullable($body['address'] ?? null),
            'city' => $this->nullable($body['city'] ?? null),
            'st' => $this->nullable($body['state'] ?? null),
            'area' => isset($body['total_area_sqm']) && $body['total_area_sqm'] !== '' ? (float) $body['total_area_sqm'] : null,
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $stmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    public function updateLocation(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $this->pdo->prepare(
            'UPDATE facility_locations SET name = :name, address = :addr, city = :city, state = :st WHERE id = :id AND tenant_id = :t'
        )->execute([
            'name' => trim((string) ($body['name'] ?? '')),
            'addr' => $this->nullable($body['address'] ?? null),
            'city' => $this->nullable($body['city'] ?? null),
            'st' => $this->nullable($body['state'] ?? null),
            'id' => $id,
            't' => $tenantId,
        ]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function summary(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $locFilter = !empty($_GET['location_id']) ? ' AND location_id = :lid' : '';
        $params = ['t' => $tenantId];
        if (!empty($_GET['location_id'])) {
            $params['lid'] = (string) $_GET['location_id'];
        }

        $opStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM facility_hard_assets WHERE tenant_id = :t AND status = 'operacional' {$locFilter}"
        );
        $opStmt->execute($params);

        $prevStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM facility_hard_assets
             WHERE tenant_id = :t AND next_maintenance_date IS NOT NULL
               AND next_maintenance_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) {$locFilter}"
        );
        $prevStmt->execute($params);

        $compStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM facility_compliance_docs
             WHERE tenant_id = :t AND status IN ('vencendo', 'vencido') {$locFilter}"
        );
        $compStmt->execute($params);

        $tktStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM it_tickets
             WHERE tenant_id = :t AND assigned_queue = 'facilities' AND status NOT IN ('resolvido', 'concluido')"
        );
        $tktStmt->execute(['t' => $tenantId]);

        echo json_encode([
            'ok' => true,
            'data' => [
                'operational_assets' => (int) $opStmt->fetchColumn(),
                'preventive_due_30d' => (int) $prevStmt->fetchColumn(),
                'compliance_alerts' => (int) $compStmt->fetchColumn(),
                'open_facility_tickets' => (int) $tktStmt->fetchColumn(),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function listAssets(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $sql = 'SELECT a.*, l.name AS location_name
                FROM facility_hard_assets a
                INNER JOIN facility_locations l ON l.id = a.location_id AND l.tenant_id = a.tenant_id
                WHERE a.tenant_id = :t';
        $params = ['t' => $tenantId];

        if (!empty($_GET['location_id'])) {
            $sql .= ' AND a.location_id = :lid';
            $params['lid'] = (string) $_GET['location_id'];
        }
        if (!empty($_GET['discipline'])) {
            $sql .= ' AND a.discipline = :disc';
            $params['disc'] = (string) $_GET['discipline'];
        }

        $sql .= ' ORDER BY a.asset_code ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createAsset(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $locId = trim((string) ($body['location_id'] ?? ''));
        $code = trim((string) ($body['asset_code'] ?? ''));
        $disc = trim((string) ($body['discipline'] ?? ''));
        $type = trim((string) ($body['equipment_type'] ?? ''));

        if ($locId === '' || $code === '' || $disc === '' || $type === '') {
            $this->jsonError(422, 'Unidade, tag predial, disciplina e tipo são obrigatórios.');
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO facility_hard_assets (
                tenant_id, location_id, company_id, asset_code, discipline, equipment_type,
                brand_model, serial_number, floor_zone, maintenance_frequency, next_maintenance_date, expiration_date
             ) VALUES (
                :t, :lid, :cid, :code, :disc, :type, :bm, :sn, :fz, :freq, :nmd, :exp
             )
             RETURNING id'
        );
        $stmt->execute([
            't' => $tenantId,
            'lid' => $locId,
            'cid' => $this->nullable($body['company_id'] ?? null),
            'code' => $code,
            'disc' => $disc,
            'type' => $type,
            'bm' => $this->nullable($body['brand_model'] ?? null),
            'sn' => $this->nullable($body['serial_number'] ?? null),
            'fz' => $this->nullable($body['floor_zone'] ?? null),
            'freq' => (string) ($body['maintenance_frequency'] ?? 'trimestral'),
            'nmd' => $this->nullable($body['next_maintenance_date'] ?? null),
            'exp' => $this->nullable($body['expiration_date'] ?? null),
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $stmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    public function updateAsset(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $this->pdo->prepare(
            'UPDATE facility_hard_assets
             SET equipment_type = :type, floor_zone = :fz, status = :st, next_maintenance_date = :nmd
             WHERE id = :id AND tenant_id = :t'
        )->execute([
            'type' => trim((string) ($body['equipment_type'] ?? '')),
            'fz' => $this->nullable($body['floor_zone'] ?? null),
            'st' => (string) ($body['status'] ?? 'operacional'),
            'nmd' => $this->nullable($body['next_maintenance_date'] ?? null),
            'id' => $id,
            't' => $tenantId,
        ]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function recordMaintenance(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $aStmt = $this->pdo->prepare('SELECT * FROM facility_hard_assets WHERE id = :id AND tenant_id = :t LIMIT 1');
        $aStmt->execute(['id' => $id, 't' => $tenantId]);
        $asset = $aStmt->fetch();
        if (!$asset) {
            $this->jsonError(404, 'Ativo predial não encontrado.');
            return;
        }

        $performedDate = trim((string) ($body['performed_date'] ?? date('Y-m-d')));
        $nextDueDate = $this->nullable($body['next_due_date'] ?? null);
        $cost = (float) ($body['cost'] ?? 0);

        $this->pdo->prepare(
            'INSERT INTO facility_maintenance_logs (
                tenant_id, hard_asset_id, maintenance_type, performed_date, next_due_date,
                vendor_name, technician_name, cost, notes, recorded_by_user_id
             ) VALUES (
                :t, :aid, :mt, :pd, :nd, :vn, :tn, :cost, :notes, :uid
             )'
        )->execute([
            't' => $tenantId,
            'aid' => $id,
            'mt' => (string) ($body['maintenance_type'] ?? 'preventiva'),
            'pd' => $performedDate,
            'nd' => $nextDueDate,
            'vn' => $this->nullable($body['vendor_name'] ?? null),
            'tn' => $this->nullable($body['technician_name'] ?? null),
            'cost' => $cost,
            'notes' => $this->nullable($body['notes'] ?? null),
            'uid' => $userId,
        ]);

        $this->pdo->prepare(
            'UPDATE facility_hard_assets SET last_maintenance_date = :pd, next_maintenance_date = COALESCE(:nd, next_maintenance_date) WHERE id = :id AND tenant_id = :t'
        )->execute(['pd' => $performedDate, 'nd' => $nextDueDate, 'id' => $id, 't' => $tenantId]);

        if ($cost > 0) {
            $this->pdo->prepare(
                "INSERT INTO financial_entries (tenant_id, company_id, entry_type, description, amount, due_date, status)
                 VALUES (:t, :c, 'despesa', :desc, :amt, :due, 'previsto')"
            )->execute([
                't' => $tenantId,
                'c' => $asset['company_id'],
                'desc' => '[Facilities] Manutenção ' . $asset['asset_code'] . ' - ' . $asset['equipment_type'],
                'amt' => $cost,
                'due' => $performedDate,
            ]);
        }

        http_response_code(201);
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function listCompliance(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $sql = 'SELECT d.*, l.name AS location_name
                FROM facility_compliance_docs d
                INNER JOIN facility_locations l ON l.id = d.location_id AND l.tenant_id = d.tenant_id
                WHERE d.tenant_id = :t';
        $params = ['t' => $tenantId];
        if (!empty($_GET['location_id'])) {
            $sql .= ' AND d.location_id = :lid';
            $params['lid'] = (string) $_GET['location_id'];
        }
        $sql .= ' ORDER BY d.valid_until ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function createCompliance(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $locId = trim((string) ($_POST['location_id'] ?? ''));
        $cat = trim((string) ($_POST['doc_category'] ?? 'outros'));
        $title = trim((string) ($_POST['title'] ?? ''));
        $issued = trim((string) ($_POST['issued_date'] ?? date('Y-m-d')));
        $validUntil = trim((string) ($_POST['valid_until'] ?? date('Y-m-d', strtotime('+1 year'))));

        if ($locId === '' || $title === '' || !isset($_FILES['file'])) {
            $this->jsonError(422, 'Unidade, título e arquivo PDF são obrigatórios.');
            return;
        }

        $file = $_FILES['file'];
        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $tmpPath) : '';
        if ($finfo !== false) finfo_close($finfo);

        if ($mime !== 'application/pdf') {
            $this->jsonError(422, 'Envie apenas arquivos PDF.');
            return;
        }

        $base = $_ENV['STORAGE_PATH'] ?? getenv('STORAGE_PATH') ?: (__DIR__ . '/../../../../storage');
        if (!str_starts_with($base, '/') && !preg_match('/^[A-Za-z]:\\\\/', $base)) {
            $base = __DIR__ . '/../../../../public/' . $base;
        }
        $dir = rtrim($base, '/\\') . "/private/facilities_docs/{$tenantId}";
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $this->jsonError(500, 'Falha ao criar diretório.');
            return;
        }

        $filename = bin2hex(random_bytes(16)) . '.pdf';
        move_uploaded_file($tmpPath, "{$dir}/{$filename}");

        $stmt = $this->pdo->prepare(
            "INSERT INTO facility_compliance_docs (
                tenant_id, location_id, doc_category, title, protocol_or_number, issued_date, valid_until, file_storage_path, status
             ) VALUES (
                :t, :lid, :cat, :title, :prot, :iss, :val, :path, 'vigente'
             )
             RETURNING id"
        );
        $stmt->execute([
            't' => $tenantId,
            'lid' => $locId,
            'cat' => $cat,
            'title' => $title,
            'prot' => $this->nullable($_POST['protocol_or_number'] ?? null),
            'iss' => $issued,
            'val' => $validUntil,
            'path' => $filename,
        ]);

        http_response_code(201);
        echo json_encode(['ok' => true, 'data' => ['id' => (string) $stmt->fetchColumn()]], JSON_UNESCAPED_UNICODE);
    }

    private function readJsonBody(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function nullable(mixed $value): ?string
    {
        if ($value === null) return null;
        $str = trim((string) $value);
        return $str === '' ? null : $str;
    }

    private function jsonError(int $status, string $message): void
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    }
}
