<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #111;
            margin: 0;
            padding: 24px 32px;
        }
        .muted { color: #666; }
        .small { font-size: 9px; }
        .accent { color: #0F766E; }
        .bold { font-weight: bold; }
        .title-doc {
            font-size: 22px;
            font-weight: bold;
            color: #0F766E;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .doc-badge {
            display: inline-block;
            margin-top: 6px;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .doc-badge-cancel { color: #EF4444; }
        .doc-badge-paid { color: #0F766E; }
        .doc-badge-draft { color: #666; }
        .section-heading {
            font-size: 9px;
            font-weight: bold;
            color: #0F766E;
            text-transform: uppercase;
            margin-bottom: 6px;
        }
        table.layout { width: 100%; border-collapse: collapse; }
        table.layout td { vertical-align: top; }
        .issuer-name { font-size: 16px; font-weight: bold; margin: 8px 0 4px; }
        .logo img { max-height: 48px; max-width: 160px; }
        table.meta { margin-left: auto; border-collapse: collapse; }
        table.meta td { padding: 2px 0 2px 12px; text-align: right; }
        table.meta td.label { color: #666; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 20px; }
        table.items thead th {
            background: #0F766E;
            color: #fff;
            font-size: 9px;
            text-transform: uppercase;
            padding: 8px 6px;
            text-align: left;
        }
        table.items thead th.num { text-align: right; }
        table.items thead th.qty { text-align: center; }
        table.items tbody td {
            border-bottom: 1px solid #ddd;
            padding: 8px 6px;
            vertical-align: top;
        }
        table.items tbody td.num { text-align: right; }
        table.items tbody td.qty { text-align: center; }
        table.items thead { display: table-header-group; }
        .totals-wrap { page-break-inside: avoid; margin-top: 16px; }
        table.totals { margin-left: auto; border-collapse: collapse; min-width: 260px; }
        table.totals td { padding: 4px 0 4px 16px; text-align: right; }
        table.totals td.label { text-align: left; color: #333; }
        table.totals tr.grand td {
            background: #0F766E;
            color: #fff;
            font-weight: bold;
            padding: 10px 12px;
        }
        table.totals tr.grand td.label { text-align: left; }
        table.totals tr.after-total td { padding-top: 8px; }
        .footer-block { margin-top: 24px; }
        .bank { margin-top: 12px; }
        .legal-note { margin-top: 16px; }
    </style>
</head>
<body>
    <table class="layout">
        <tr>
            <td style="width: 55%;">
                <div class="logo">
                    @if(!empty($issuer['logo']))
                        <img src="{{ $issuer['logo'] }}" alt="">
                    @endif
                </div>
                <div class="issuer-name">{{ $issuer['name'] }}</div>
                @if(!empty($issuer['legal_name']))
                    <div class="muted">{{ $issuer['legal_name'] }}</div>
                @endif
                @if(!empty($issuer['tax_id']))
                    <div class="muted">{{ $issuer['tax_id'] }}</div>
                @endif
                @if(!empty($issuer['contact_line']))
                    <div class="small muted" style="margin-top: 6px;">{{ $issuer['contact_line'] }}</div>
                @endif
                @foreach($issuer['address_lines'] as $line)
                    <div class="small muted">{{ $line }}</div>
                @endforeach
            </td>
            <td style="width: 45%;">
                <div style="text-align: right;">
                    <div class="title-doc">{{ $title }}</div>
                    @if(!empty($badge))
                        <span class="doc-badge doc-badge-{{ $badge['tone'] }}">{{ $badge['text'] }}</span>
                    @endif
                </div>
                <table class="meta">
                    @foreach($meta as $row)
                        <tr>
                            <td class="label">{{ $row['label'] }}</td>
                            <td class="bold">{{ $row['value'] }}</td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    <div style="margin-top: 24px;">
        <div class="section-heading">{{ $recipient_heading }}</div>
        @if(!empty($recipient['name']))
            <div class="bold">{{ $recipient['name'] }}</div>
        @endif
        @if(!empty($recipient['attention']))
            <div class="small muted">{{ $recipient['attention'] }}</div>
        @endif
        @if(!empty($recipient['tax_id']))
            <div class="small muted">{{ $recipient['tax_id'] }}</div>
        @endif
        @if(!empty($recipient['contact_line']))
            <div class="small muted">{{ $recipient['contact_line'] }}</div>
        @endif
        @foreach($recipient['address_lines'] as $line)
            <div class="small muted">{{ $line }}</div>
        @endforeach
    </div>

    <table class="items">
        <thead>
            <tr>
                <th style="width: {{ $show_discount ? '38%' : '48%' }};">{{ $columns['description'] }}</th>
                <th class="qty" style="width: 8%;">{{ $columns['qty'] }}</th>
                <th class="num" style="width: 14%;">{{ $columns['unit_price'] }}</th>
                @if($show_discount)
                    <th class="num" style="width: 12%;">{{ $columns['discount'] }}</th>
                @endif
                <th class="num" style="width: 14%;">{{ $columns['amount'] }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $item)
                <tr>
                    <td>
                        <span class="bold">{{ $item['name'] }}</span>
                        @if(!empty($item['description']))
                            <br><span class="small muted">{{ $item['description'] }}</span>
                        @endif
                    </td>
                    <td class="qty">{{ $item['quantity'] }}</td>
                    <td class="num">${{ $item['unit_price'] }}</td>
                    @if($show_discount)
                        <td class="num">{{ $item['discount'] ?? '' }}</td>
                    @endif
                    <td class="num">${{ $item['amount'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="totals-wrap">
        <table class="totals">
            @foreach($totals as $row)
                <tr>
                    <td class="label">{{ $row['label'] }}</td>
                    <td>{{ str_starts_with($row['amount'], '-') ? '-$'.substr($row['amount'], 1) : '$'.$row['amount'] }}</td>
                </tr>
            @endforeach
            <tr class="grand">
                <td class="label">{{ $grand_total['label'] }}</td>
                <td>${{ $grand_total['amount'] }}</td>
            </tr>
            @foreach($after_total ?? [] as $row)
                <tr class="after-total">
                    <td class="label">{{ $row['label'] }}</td>
                    <td>${{ $row['amount'] }}</td>
                </tr>
            @endforeach
        </table>
    </div>

    <div class="footer-block">
        <div class="section-heading">{{ $notes_heading }}</div>
        <div class="small muted">{{ $currency_note }}</div>
        @if(!empty($exchange_note))
            <div class="small muted" style="margin-top: 4px;">{{ $exchange_note }}</div>
        @endif
        @if(!empty($notes))
            <div class="small muted" style="margin-top: 8px;">{!! nl2br(e($notes)) !!}</div>
        @endif
        @if($bank)
            <div class="bank small muted">
                <span class="bold accent">{{ $bank_labels['heading'] }}</span>
                @if(!empty($bank['bank_name']))
                    <div>{{ $bank['bank_name'] }}</div>
                @endif
                @if(!empty($bank['account']))
                    <div>{{ $bank_labels['account'] }}: {{ $bank['account'] }}</div>
                @endif
                @if(!empty($bank['clabe']))
                    <div>{{ $bank_labels['clabe'] }}: {{ $bank['clabe'] }}</div>
                @endif
            </div>
        @endif
        @if(!empty($legal_note))
            <div class="legal-note small muted">{{ $legal_note }}</div>
        @endif
    </div>
</body>
</html>