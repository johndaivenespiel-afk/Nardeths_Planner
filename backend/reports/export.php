<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/report_data.php';
require_user('admin');

function export_title(string $key): string { return ucfirst($key).' Report'; }
function export_period(array $f): string { return $f['from'] ? ($f['from'].' to '.($f['to'] ?? 'present')) : 'All dates'; }
function export_cell(mixed $v): string { return is_scalar($v) ? (string)$v : ''; }
function xml_escape(string $s): string { return htmlspecialchars($s, ENT_XML1|ENT_QUOTES, 'UTF-8'); }
function export_money(string $key,mixed $value): string { return in_array($key,['total_amount','paid','balance','amount','booking_value','package_price','avg_price','historical_value','collected','outstanding'],true) ? 'PHP '.number_format((float)$value,2) : export_cell($value); }

function xlsx_download(array $data): never
{
    if (!class_exists(ZipArchive::class)) { http_response_code(501); exit('Excel export requires the PHP Zip extension enabled in XAMPP.'); }
    $title=export_title($data['report']); $sheetRows=[];
    $sheetRows[]=['Nardeth\'s Planner']; $sheetRows[]=[$title]; $sheetRows[]=['Reporting period',export_period($data['filters'])]; $sheetRows[]=['Generated',date('Y-m-d H:i:s')]; $sheetRows[]=[];
    foreach($data['summary'] as $label=>$value)$sheetRows[]=[ucwords(str_replace('_',' ',$label)),is_numeric($value)?(string)$value:export_cell($value)];
    $sheetRows[]=[]; $sheetRows[]=array_values($data['columns']);
    foreach($data['rows'] as $row){$line=[];foreach($data['columns'] as $key=>$label)$line[]=export_cell($row[$key]??'');$sheetRows[]=$line;}
    $maxCols=max(array_map('count',$sheetRows));$colName=static function(int $n):string{$s='';while($n){$n--; $s=chr(65+$n%26).$s;$n=intdiv($n,26);}return $s;};
    $currencyKeys=['total_amount','paid','balance','amount','booking_value','package_price','avg_price','historical_value'];$dateKeys=['event_date','created_at','payment_date'];$detailStart=7+count($data['summary']);$detailKeys=array_keys($data['columns']);
    $xmlRows='';foreach($sheetRows as $ri=>$cells){$r=$ri+1;$xmlCells='';foreach($cells as $ci=>$value){$ref=$colName($ci+1).$r;$value=(string)$value;$style=0;if($ri>=5&&$ri<5+count($data['summary'])&&$ci===1){$summaryKey=array_keys($data['summary'])[$ri-5]??'';if(in_array($summaryKey,$currencyKeys,true))$style=1;}if($ri>=$detailStart){$key=$detailKeys[$ci]??'';if(in_array($key,$currencyKeys,true))$style=1;elseif(in_array($key,$dateKeys,true)&&$value!==''){$stamp=strtotime($value);if($stamp!==false){$value=(string)(($stamp-strtotime('1899-12-30'))/86400);$style=2;}}}if(is_numeric($value)&&$value!==''&&strlen($value)<16)$xmlCells.='<c r="'.$ref.'"'.($style?' s="'.$style.'"':'').'><v>'.xml_escape($value).'</v></c>';else $xmlCells.='<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.xml_escape($value).'</t></is></c>';}$xmlRows.='<row r="'.$r.'">'.$xmlCells.'</row>';}
    $cols='';for($i=1;$i<=$maxCols;$i++)$cols.='<col min="'.$i.'" max="'.$i.'" width="24" customWidth="1"/>';
    $files=[
      '[Content_Types].xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
      '_rels/.rels'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
      'xl/workbook.xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>',
      'xl/_rels/workbook.xml.rels'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
      'xl/styles.xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="2"><numFmt numFmtId="164" formatCode="&quot;₱&quot;#,##0.00"/><numFmt numFmtId="165" formatCode="yyyy-mm-dd hh:mm"/></numFmts><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
      'xl/worksheets/sheet1.xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>'.$cols.'</cols><sheetData>'.$xmlRows.'</sheetData></worksheet>'
    ];
    $tmp=tempnam(sys_get_temp_dir(),'nardeth-xlsx-');$zip=new ZipArchive();if($zip->open($tmp,ZipArchive::OVERWRITE)!==true){http_response_code(500);exit('Could not build workbook.');}foreach($files as $name=>$content)$zip->addFromString($name,$content);$zip->close();
    $filename=ucfirst($data['report']).'_Report_'.date('Y-m-d').'.xlsx';header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="'.$filename.'"');header('Content-Length: '.filesize($tmp));header('Cache-Control: no-store');readfile($tmp);unlink($tmp);exit;
}

function pdf_text(string $s): string { $s=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$s) ?: '';return str_replace(['\\','(',')',"\r"],['\\\\','\\(','\\)',''], $s); }
function pdf_download(array $data): never
{
    $lines=["Nardeth's Planner",export_title($data['report']),'Reporting period: '.export_period($data['filters']),'Generated: '.date('Y-m-d H:i:s'),''];
    foreach($data['summary'] as $k=>$v)$lines[]=ucwords(str_replace('_',' ',$k)).': '.export_money($k,$v);
    $lines[]='';$lines[]=implode(' | ',array_values($data['columns']));$lines[]=str_repeat('-',110);
    foreach($data['rows'] as $row){$parts=[];foreach($data['columns'] as $key=>$label){$v=export_money($key,$row[$key]??'');$parts[]=$label.': '.$v;}$text=implode(' | ',$parts);foreach(explode("\n",wordwrap($text,105,"\n",true)) as $line)$lines[]=$line;}
    $chunks=array_chunk($lines,48);if(!$chunks)$chunks=[[]];$objects=[];$objects[1]='<< /Type /Catalog /Pages 2 0 R >>';$kids=[];$fontId=3+count($chunks)*2;
    foreach($chunks as $i=>$chunk){$pageId=3+$i*2;$contentId=$pageId+1;$kids[]="$pageId 0 R";$stream="BT\n/F1 9 Tf\n45 800 Td\n13 TL\n";foreach($chunk as $line)$stream.='('.pdf_text($line).") Tj\nT*\n";$stream.='('.pdf_text('Page '.($i+1).' of '.count($chunks)).") Tj\nET";$objects[$pageId]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 '.$fontId.' 0 R >> >> /Contents '.$contentId.' 0 R >>';$objects[$contentId]='<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";}
    $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($chunks).' >>';$objects[$fontId]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';ksort($objects);$pdf="%PDF-1.4\n";$offsets=[0];foreach($objects as $id=>$obj){$offsets[$id]=strlen($pdf);$pdf.="$id 0 obj\n$obj\nendobj\n";}$xref=strlen($pdf);$pdf.="xref\n0 ".(max(array_keys($objects))+1)."\n0000000000 65535 f \n";for($i=1;$i<=max(array_keys($objects));$i++)$pdf.=sprintf('%010d 00000 n ', $offsets[$i]??0)."\n";$pdf.='trailer << /Size '.(max(array_keys($objects))+1).' /Root 1 0 R >>'."\nstartxref\n$xref\n%%EOF";
    $filename=ucfirst($data['report']).'_Report_'.date('Y-m-d').'.pdf';header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$filename.'"');header('Content-Length: '.strlen($pdf));header('Cache-Control: no-store');echo $pdf;exit;
}

try{$data=run_report(report_filters($_GET));$format=(string)($_GET['format']??'');if($format==='xlsx')xlsx_download($data);if($format==='pdf')pdf_download($data);http_response_code(400);echo 'Choose a valid export format.';}catch(Throwable $e){error_log('Reports export: '.$e->getMessage());http_response_code(500);echo 'Report export could not be generated.';}
