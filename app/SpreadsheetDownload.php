<?php

declare(strict_types=1);

namespace FirmFlow;

use ZipArchive;

final class SpreadsheetDownload
{
    public static function csv(string $name, array $rows): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$name.'"');
        $file = fopen('php://output', 'wb');
        foreach ($rows as $row) {
            $safe = array_map(static fn (string $value) => preg_match('/\A[=+\-@\t\r]/', $value) ? "'".$value : $value, $row);
            fputcsv($file, $safe, escape: '', eol: "\r\n");
        }
        fclose($file);
        exit;
    }

    public static function xlsx(string $name, array $rows): never
    {
        $path = tempnam(sys_get_temp_dir(), 'firmflow-xlsx-');
        if ($path === false) {
            throw new \RuntimeException('Could not create a temporary workbook.');
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Could not open the workbook.');
            }
            $sheet = ['<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'];
            foreach ($rows as $i => $row) {
                $number = $i + 1;
                $cells = '';
                foreach ($row as $column => $value) {
                    $ref = chr(65 + $column).$number;
                    $safe = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_DISALLOWED | ENT_SUBSTITUTE, 'UTF-8');
                    $cells .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.$safe.'</t></is></c>';
                }
                $sheet[] = '<row r="'.$number.'">'.$cells.'</row>';
            }
            $sheet[] = '</sheetData></worksheet>';
            $entries = [
                '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                    <Default Extension="xml" ContentType="application/xml"/>
                    <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                    <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
                '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
                    xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Tasks" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
                'xl/worksheets/sheet1.xml' => implode('', $sheet),
            ];
            foreach ($entries as $file => $xml) {
                if (!$zip->addFromString($file, '<?xml version="1.0" encoding="UTF-8"?>'.$xml)) {
                    throw new \RuntimeException('Could not add a workbook entry.');
                }
            }
            if (!$zip->close()) {
                throw new \RuntimeException('Could not save the workbook.');
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="'.$name.'"');
            readfile($path);
        } finally {
            unlink($path);
        }
        exit;
    }
}
