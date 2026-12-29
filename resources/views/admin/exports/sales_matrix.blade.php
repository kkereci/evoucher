<table>
    <thead>
    <tr>
        <th>Data</th>
        @foreach($types as $type)
            <th>{{ $type->value }}</th>
        @endforeach
    </tr>
    </thead>
    <tbody>
    @foreach($matrix as $date => $row)
        <tr>
            <td>{{ \Carbon\Carbon::parse($date)->format('d-m-Y') }}</td>
            @foreach($types as $type)
                <td>{{ $row[$type->value] }}</td>
            @endforeach
        </tr>
    @endforeach
    <tr>
        <td><strong>Total</strong></td>
        @foreach($types as $type)
            <td><strong>{{ $totalPerType[$type->value] ?? 0 }}</strong></td>
        @endforeach
    </tr>
    </tbody>
</table>
