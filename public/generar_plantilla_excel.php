<?php
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="plantilla_estudiantes.xls"');
header('Cache-Control: no-cache, must-revalidate');
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <!--[if gte mso 9]>
    <xml>
        <x:ExcelWorkbook>
            <x:ExcelWorksheets>
                <x:ExcelWorksheet>
                    <x:Name>Plantilla</x:Name>
                    <x:WorksheetOptions>
                        <x:DisplayGridlines/>
                    </x:WorksheetOptions>
                </x:ExcelWorksheet>
            </x:ExcelWorksheets>
        </x:ExcelWorkbook>
    </xml>
    <![endif]-->
    <style type="text/css">
        th {
            background-color: #4CAF50;
            color: white;
            font-weight: bold;
            text-align: center;
            border: 1px solid #000000;
            padding: 5px;
        }
        td {
            border: 1px solid #000000;
            padding: 5px;
            white-space: nowrap;
        }
    </style>
</head>
<body>
    <table border="1" cellpadding="0" cellspacing="0">
        <tr>
            <th style="width:120px">RUT</th>
            <th style="width:200px">NOMBRES</th>
            <th style="width:200px">APELLIDOS</th>
            <th style="width:120px">CURSO</th>
        </tr>
        <tr>
            <td>23.984.754-4</td>
            <td>Benjamín Alexander</td>
            <td>Sepúlveda González</td>
            <td>5° Básica A</td>
        </tr>
    </table>
</body>
</html>