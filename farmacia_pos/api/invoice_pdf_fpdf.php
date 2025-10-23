<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/fpdf/fpdf.php';

$venta_id = isset($_GET['venta_id']) ? intval($_GET['venta_id']) : 0;
if (!$venta_id) { 
    echo 'venta_id requerido'; 
    exit; 
}

$stmt = $pdo->prepare("
    SELECT v.*, u.username 
    FROM ventas v 
    LEFT JOIN usuarios u ON u.id = v.usuario_id 
    WHERE v.id = ?
");
$stmt->execute([$venta_id]);
$venta = $stmt->fetch();
if (!$venta) { 
    echo 'Venta no encontrada'; 
    exit; 
}

$items = $pdo->prepare("
    SELECT vi.*, p.nombre_comercial 
    FROM venta_items vi 
    LEFT JOIN productos p ON p.id = vi.producto_id 
    WHERE vi.venta_id = ?
");
$items->execute([$venta_id]);
$rows = $items->fetchAll();

class PDF_Invoice extends FPDF {
    function Header() {
        $logoWidth = 45;
        $this->Image('https://hospitalhilariogalindo.org/wp-content/uploads/2024/12/logo_mc.png', 10, 10, $logoWidth);

        $this->SetFont('Arial','B',14);
        $this->Cell(0,8,utf8_decode('HOSPITAL DR. HILARIO GALINDO'),0,1,'R');
        $this->SetFont('Arial','',10);
        $this->Cell(0,6,utf8_decode('Dirección: Retalhuleu, Guatemala'),0,1,'R');
        $this->Cell(0,6,'Tel: (502) 7771-1234 | Email: info@hospitalhilariogalindo.org',0,1,'R');
        $this->Ln(5);
        $this->Cell(0,0,'','T');
        $this->Ln(10);
    }

    function Footer() {
        $this->SetY(-20);
        $this->SetFont('Arial','I',9);
        $this->Cell(0,10,utf8_decode('Gracias por su compra. ¡Que tenga un excelente día!'),0,1,'C');
        $this->SetFont('Arial','',8);
        $this->Cell(0,5,utf8_decode('Documento generado electrónicamente por el sistema de ventas - Hospital Hilario Galindo'),0,0,'C');
    }
}

$pdf = new PDF_Invoice();
$pdf->AddPage();

$pdf->SetFont('Arial','B',16);
$pdf->Cell(0,10,utf8_decode("Factura #$venta_id"),0,1,'C');
$pdf->Ln(2);

$pdf->SetFont('Arial','',11);
$pdf->Cell(0,6,'Fecha: '.date('d/m/Y H:i', strtotime($venta['created_at'])),0,1,'C');
$pdf->Ln(8);

$pdf->SetFont('Arial','B',12);
$pdf->Cell(0,7,utf8_decode('Datos de la Venta'),0,1);
$pdf->SetFont('Arial','',11);
$pdf->Cell(95,6,utf8_decode('Vendedor: '.$venta['username']),0,0);
$pdf->Cell(95,6,utf8_decode('Método de pago: Efectivo'),0,1);
$pdf->Ln(5);

$pdf->SetFont('Arial','B',12);
$pdf->SetFillColor(240,240,240);
$pdf->Cell(80,8,utf8_decode('Producto'),1,0,'C',true);
$pdf->Cell(25,8,'Cantidad',1,0,'C',true);
$pdf->Cell(35,8,'Precio Unitario',1,0,'C',true);
$pdf->Cell(40,8,'Subtotal',1,1,'C',true);

$pdf->SetFont('Arial','',11);
$total = 0;
foreach ($rows as $r){
    $subtotal = $r['cantidad'] * $r['precio_unit'];
    $total += $subtotal;

    $pdf->Cell(80,8,utf8_decode($r['nombre_comercial']),1);
    $pdf->Cell(25,8,$r['cantidad'],1,0,'C');
    $pdf->Cell(35,8,'Q '.number_format($r['precio_unit'],2),1,0,'R');
    $pdf->Cell(40,8,'Q '.number_format($subtotal,2),1,1,'R');
}

$pdf->Ln(6);
$pdf->SetFont('Arial','B',12);
$pdf->Cell(0,0,'','T');
$pdf->Ln(5);
$pdf->Cell(140,8,'Subtotal:',0,0,'R');
$pdf->Cell(40,8,'Q '.number_format($total,2),0,1,'R');
$pdf->Cell(140,8,'IVA (12%):',0,0,'R');
$pdf->Cell(40,8,'Q '.number_format($total * 0.12,2),0,1,'R');
$pdf->Cell(140,8,'Total a pagar:',0,0,'R');
$pdf->SetFont('Arial','B',14);
$pdf->Cell(40,8,'Q '.number_format($total * 1.12,2),0,1,'R');

$pdf->Ln(15);
$pdf->SetFont('Arial','I',10);
$pdf->MultiCell(0,6,utf8_decode('Este documento no tiene validez fiscal. Es una representación generada por el sistema interno de ventas del Hospital Dr. Hilario Galindo.'),0,'C');

$pdf->Output('I','factura_'.$venta_id.'.pdf');
