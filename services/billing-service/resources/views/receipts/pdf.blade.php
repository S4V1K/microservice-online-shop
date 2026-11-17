<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Чек № {{ $receipt->order_id }}</title>
    <style>
        body {
            font-family: 'DejaVu Sans', sans-serif; /* кириллица */
            font-size: 12px;
            color: #222;
            margin: 30px;
        }
        .header {
            text-align: center;
            margin-bottom: 20px;
        }
        .header h1 {
            font-size: 18px;
            margin: 0 0 4px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 16px 0;
        }
        th, td {
            border: 1px solid #ccc;
            padding: 6px 8px;
            text-align: left;
        }
        th {
            background: #f5f5f5;
        }
        .right { text-align: right; }
        .totals {
            margin-top: 12px;
            width: auto;
            margin-left: auto;
        }
        .totals td { border: none; padding: 2px 8px; }
        .grand { font-weight: bold; font-size: 14px; }
        .footer {
            margin-top: 24px;
            font-size: 10px;
            color: #888;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Чек</h1>
        <div>Заказ № {{ $receipt->order_id }}</div>
        <div>Покупатель: {{ $receipt->user_id }}</div>
        <div>{{ $receipt->created_at->format('d.m.Y H:i') }} </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Товар</th>
                <th class="right">Кол-во</th>
                <th class="right">Цена</th>
                <th class="right">Сумма</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($receipt->items as $item)
                <tr>
                    <td>{{ $item['product_id'] }}</td>
                    <td class="right">{{ $item['qty'] }}</td>
                    <td class="right">{{ $item['unit_price'] }}</td>
                    <td class="right">{{ bcmul($item['qty'], $item['unit_price'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>В т.ч. НДС (20%)</td>
            <td class="right">{{ $receipt->tax_total }}</td>
        </tr>
        <tr>
            <td>Валюта</td>
            <td class="right">{{ $receipt->currency }}</td>
        </tr>
        <tr class="grand">
            <td>Итого</td>
            <td class="right">{{ $receipt->total }} {{ $receipt->currency }}</td>
        </tr>
    </table>

    <div class="footer">
        Статус: {{ $receipt->status->value }} · Спасибо за покупку!
    </div>
</body>
</html>
