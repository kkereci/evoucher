<table>
    <tr>
        <th>Lloji</th>
        <th>Disponueshëm</th>
        <th>Shitur</th>
        <th>Shitur Credins</th>
        <th>Shitur BKT</th>
        <th>Përdorur</th>
        <th>Arkivuar</th>
        <th>Total</th>
    </tr>
    @foreach($stats as $row)
        <tr>
            <td>{{ $row['lloji'] }}</td>
            <td>{{ $row['disponueshem'] }}</td>
            <td>{{ $row['shitur'] }}</td>
            <td>{{ $row['shitur_credins'] }}</td>
            <td>{{ $row['shitur_bkt'] }}</td>
            <td>{{ $row['perdorur'] }}</td>
            <td>{{ $row['arkivuar'] }}</td>
            <td>{{ $row['total'] }}</td>
        </tr>
    @endforeach
    <tr>
        <td><strong>Total</strong></td>
        <td><strong>{{ $stats->sum('disponueshem') }}</strong></td>
        <td><strong>{{ $stats->sum('shitur') }}</strong></td>
        <td><strong>{{ $stats->sum('shitur_credins') }}</strong></td>
        <td><strong>{{ $stats->sum('shitur_bkt') }}</strong></td>
        <td><strong>{{ $stats->sum('perdorur') }}</strong></td>
        <td><strong>{{ $stats->sum('arkivuar') }}</strong></td>
        <td><strong>{{ $stats->sum('total') }}</strong></td>
    </tr>

</table>
