<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/functions.php';
require_once __DIR__ . '/../../config/data.php';
require_once __DIR__ . '/../../config/settings.php';

if (!user_is_admin($currentUser)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Bu dışa aktarma işlemini yalnızca admin kullanabilir.');
}

try {
    $exportSettings = system_settings();
    $institutionName = $exportSettings['kurum_adi'] !== '' ? $exportSettings['kurum_adi'] : PROJECT_NAME;
    $rows = export_product_movements($exportSettings['ariza_kargo_hedefi']);
} catch (Throwable $exception) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit(app_user_error_message($exception, 'Excel dosyası şu anda hazırlanamıyor.'));
}

function xml_cell(string $value, string $style = 'CellText'): string
{
    return '<Cell ss:StyleID="' . htmlspecialchars($style, ENT_QUOTES | ENT_XML1, 'UTF-8') . '"><Data ss:Type="String">'
        . htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8')
        . '</Data></Cell>';
}

function xml_number_cell(int $value): string
{
    return '<Cell ss:StyleID="CellNumber"><Data ss:Type="Number">' . $value . '</Data></Cell>';
}

$fileName = 'Transfer_Servis_Urun_Hareketleri_' . date('Y-m-d_H-i') . '.xls';
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
?>
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
 xmlns:o="urn:schemas-microsoft-com:office:office"
 xmlns:x="urn:schemas-microsoft-com:office:excel"
 xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"
 xmlns:html="http://www.w3.org/TR/REC-html40">
 <DocumentProperties xmlns="urn:schemas-microsoft-com:office:office">
  <Title><?= htmlspecialchars($institutionName, ENT_QUOTES | ENT_XML1, 'UTF-8') ?> Ürün Hareketleri</Title>
  <Author><?= htmlspecialchars($institutionName, ENT_QUOTES | ENT_XML1, 'UTF-8') ?></Author>
  <Created><?= gmdate('Y-m-d\TH:i:s\Z') ?></Created>
 </DocumentProperties>
 <ExcelWorkbook xmlns="urn:schemas-microsoft-com:office:excel">
  <ProtectStructure>False</ProtectStructure>
  <ProtectWindows>False</ProtectWindows>
 </ExcelWorkbook>
 <Styles>
  <Style ss:ID="Default" ss:Name="Normal">
   <Alignment ss:Vertical="Center"/>
   <Font ss:FontName="Arial" ss:Size="10"/>
  </Style>
  <Style ss:ID="Title">
   <Alignment ss:Horizontal="Left" ss:Vertical="Center"/>
   <Font ss:FontName="Arial" ss:Size="15" ss:Bold="1" ss:Color="#FFFFFF"/>
   <Interior ss:Color="#0B5FA5" ss:Pattern="Solid"/>
  </Style>
  <Style ss:ID="Subtitle">
   <Font ss:FontName="Arial" ss:Size="9" ss:Color="#5B6770"/>
   <Interior ss:Color="#E8F1FB" ss:Pattern="Solid"/>
  </Style>
  <Style ss:ID="Header">
   <Alignment ss:Horizontal="Center" ss:Vertical="Center" ss:WrapText="1"/>
   <Font ss:FontName="Arial" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/>
   <Interior ss:Color="#13315C" ss:Pattern="Solid"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#DDE5EE"/>
   </Borders>
  </Style>
  <Style ss:ID="CellText">
   <Alignment ss:Vertical="Center" ss:WrapText="1"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#EAF0F6"/>
   </Borders>
  </Style>
  <Style ss:ID="CellNumber">
   <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   <NumberFormat ss:Format="0"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#EAF0F6"/>
   </Borders>
  </Style>
 </Styles>
 <Worksheet ss:Name="Ürün Hareketleri">
  <Table ss:ExpandedColumnCount="8" ss:ExpandedRowCount="<?= count($rows) + 3 ?>" x:FullColumns="1" x:FullRows="1">
   <Column ss:Width="75"/>
   <Column ss:Width="115"/>
   <Column ss:Width="180"/>
   <Column ss:Width="115"/>
   <Column ss:Width="135"/>
   <Column ss:Width="55"/>
   <Column ss:Width="95"/>
   <Column ss:Width="90"/>
   <Row ss:Height="28">
    <Cell ss:MergeAcross="7" ss:StyleID="Title"><Data ss:Type="String"><?= htmlspecialchars($institutionName, ENT_QUOTES | ENT_XML1, 'UTF-8') ?> Ürün Hareketleri</Data></Cell>
   </Row>
   <Row ss:Height="22">
    <Cell ss:MergeAcross="7" ss:StyleID="Subtitle"><Data ss:Type="String">Transfer ve arıza taleplerindeki ürünlerin kaynak ve hedef bilgileri · Oluşturulma: <?= htmlspecialchars(date('d.m.Y H:i'), ENT_QUOTES | ENT_XML1, 'UTF-8') ?></Data></Cell>
   </Row>
   <Row ss:Height="24">
    <Cell ss:StyleID="Header"><Data ss:Type="String">Tür</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">Talep No</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">Ürün / Cihaz</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">Nereden</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">Nereye</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">Adet</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">Durum</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">Tarih</Data></Cell>
   </Row>
<?php foreach ($rows as $row): ?>
   <Row ss:Height="22">
    <?= xml_cell((string) ($row['request_type'] ?? '')) ?>
    <?= xml_cell((string) ($row['request_no'] ?? '')) ?>
    <?= xml_cell((string) ($row['product'] ?? '')) ?>
    <?= xml_cell((string) ($row['source_city'] ?? '')) ?>
    <?= xml_cell((string) ($row['destination_city'] ?? '')) ?>
    <?= xml_number_cell((int) ($row['quantity'] ?? 0)) ?>
    <?= xml_cell(status_label((string) ($row['status'] ?? ''))) ?>
    <?= xml_cell(format_date_tr((string) ($row['created_at'] ?? ''))) ?>
   </Row>
<?php endforeach; ?>
  </Table>
  <AutoFilter x:Range="R3C1:R<?= count($rows) + 3 ?>C8" xmlns="urn:schemas-microsoft-com:office:excel"/>
  <WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel">
   <FreezePanes/>
   <FrozenNoSplit/>
   <SplitHorizontal>3</SplitHorizontal>
   <TopRowBottomPane>3</TopRowBottomPane>
   <ActivePane>2</ActivePane>
   <ProtectObjects>False</ProtectObjects>
   <ProtectScenarios>False</ProtectScenarios>
  </WorksheetOptions>
 </Worksheet>
</Workbook>
