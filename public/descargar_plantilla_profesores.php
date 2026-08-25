<?php
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="plantilla_profesores.xls"');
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
            <th style="width:200px">EMAIL</th>
            <th style="width:200px">GÉNERO (Masculino/Femenino)</th>
            <th style="width:200px">TIPO (Profesor/Admin)</th>
        </tr>
        <tr>
            <td>12.345.678-9</td>
            <td>Juan</td>
            <td>Pérez</td>
            <td>juan.perez@escuela.cl</td>
            <td>Masculino</td>
            <td>Profesor</td>
        </tr>
    </table>
</body>
</html>