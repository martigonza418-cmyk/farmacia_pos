<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__.'/db.php';
require_once __DIR__.'/check_role.php';
require_role('cashier');
require_once __DIR__.'/fpdf/fpdf.php';

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
$session_id = $input['session_id'] ?? null;
$closing_amount = isset($input['closing_amount']) ? floatval($input['closing_amount']) : null;
$notes = $input['notes'] ?? '';
$user_id = $_SESSION['user']['id'] ?? null;

if (!$session_id) {
    http_response_code(400);
    echo json_encode(['error'=>'session_id requerido']);
    exit;
}

try {
    // Obtener sesión
    $stmt = $pdo->prepare("SELECT cs.*, u.username, b.name AS branch_name 
                           FROM cash_sessions cs
                           JOIN users u ON cs.user_id = u.id
                           JOIN branches b ON cs.branch_id = b.id
                           WHERE cs.id = ? AND cs.status = 'open'");
    $stmt->execute([$session_id]);
    $s = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$s) {
        http_response_code(404);
        echo json_encode(['error'=>'Sesión no encontrada o ya cerrada']);
        exit;
    }

    // Actualizar cierre
    $upd = $pdo->prepare("UPDATE cash_sessions 
                          SET closing_amount = ?, closed_at = NOW(), status = 'closed', notes = ? 
                          WHERE id = ?");
    $upd->execute([$closing_amount, $notes, $session_id]);

    // Calcular diferencia
    $opening = floatval($s['opening_amount']);
    $difference = $closing_amount - $opening;

    // === Generar PDF con FPDF ===
    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->AddPage();
    $pdf->SetFont('Arial', 'B', 16);
    $pdf->Cell(190, 10, 'Reporte de Cierre de Caja', 0, 1, 'C');
    $pdf->Ln(10);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Cajero:', 0, 0);
    $pdf->Cell(100, 8, utf8_decode($s['username']), 0, 1);
    $pdf->Cell(50, 8, 'Sucursal:', 0, 0);
    $pdf->Cell(100, 8, utf8_decode($s['branch_name']), 0, 1);
    $pdf->Cell(50, 8, 'Fecha Apertura:', 0, 0);
    $pdf->Cell(100, 8, $s['opened_at'], 0, 1);
    $pdf->Cell(50, 8, 'Fecha Cierre:', 0, 0);
    $pdf->Cell(100, 8, date('Y-m-d H:i:s'), 0, 1);
    $pdf->Ln(5);

    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(50, 8, 'Monto Apertura', 1, 0, 'C');
    $pdf->Cell(50, 8, 'Monto Cierre', 1, 0, 'C');
    $pdf->Cell(50, 8, 'Diferencia', 1, 1, 'C');
    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(50, 8, 'Q '.number_format($opening, 2), 1, 0, 'C');
    $pdf->Cell(50, 8, 'Q '.number_format($closing_amount, 2), 1, 0, 'C');
    $pdf->Cell(50, 8, 'Q '.number_format($difference, 2), 1, 1, 'C');
    $pdf->Ln(10);

    $pdf->MultiCell(0, 8, 'Notas: '.utf8_decode($notes));
    $pdf->Ln(5);
    $pdf->Cell(0, 10, 'Firma del Cajero: ______________________', 0, 1);

    // Nombre del archivo
    $filename = 'cierre_caja_'.$session_id.'.pdf';

    // Guardar el PDF temporalmente
    $path = __DIR__.'/../pdf/'.$filename;
    if (!file_exists(__DIR__.'/../pdf')) {
        mkdir(__DIR__.'/../pdf', 0777, true);
    }
    $pdf->Output('F', $path);

    // Responder al front con el link
    echo json_encode(['ok'=>true, 'pdf'=>'../pdf/'.$filename]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error'=>'Error cerrando caja: '.$e->getMessage()]);
}
?>
