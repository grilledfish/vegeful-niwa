<!doctype html>
<html lang="ja"><head><meta charset="utf-8"><title>FAX発注書 {{ $document['purchase_no'] }}</title>
<style>body{font-family:sans-serif;color:#111;margin:32px}h1{text-align:center}table{width:100%;border-collapse:collapse;margin-top:24px}th,td{border:1px solid #333;padding:8px;text-align:left}.num{text-align:right}@media print{button{display:none}}</style></head>
<body><button onclick="window.print()">印刷</button><h1>FAX発注書</h1>
<p>発注番号: {{ $document['purchase_no'] }}　発注日: {{ $document['purchase_date'] }}　納品予定日: {{ $document['expected_date'] ?? '-' }}</p>
<p>仕入先: {{ $document['supplier']['name'] }}　FAX: {{ $document['supplier']['fax_number'] }}</p>
<table><thead><tr><th>コード</th><th>品名</th><th>発注単位</th><th>発注数</th><th>入数</th><th>基準数量</th><th>単価</th><th>金額</th></tr></thead><tbody>
@foreach ($document['items'] as $item)<tr><td>{{ $item['ingredient_code'] }}</td><td>{{ $item['ingredient_name'] }}</td><td>{{ $item['order_unit_type'] }}</td><td class="num">{{ $item['order_units'] }}</td><td class="num">{{ $item['units_per_case'] ?? '-' }}</td><td class="num">{{ $item['base_quantity'] }} {{ $item['base_unit'] }}</td><td class="num">{{ $item['unit_price'] }}</td><td class="num">{{ $item['amount'] }}</td></tr>@endforeach
</tbody></table><p>合計: {{ $document['total_amount'] }}</p><p>備考: {{ $document['remarks'] ?? '-' }}</p></body></html>
