@extends('layouts.app')

@section('content')
    @php
        $currencies = config('currencies');
    @endphp

    <div class="container">
        <h1>Document Types</h1>
        <!-- <a href="{{ route('documents.create') }}" class="btn btn-primary mb-3">Add Document Type</a> -->
        <table class="table">
            <thead>
            <tr>
                <th>#</th>
                <th>Main Type</th>
                <th>Value</th>
                <th>Title</th>
                <th>Price</th>
                <th>Currency</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($documentTypes as $docType)
                <tr>
                    <td>{{ $docType->id }}</td>
                    <td>{{ $docType->main_type }}</td>
                    <td>{{ $docType->value }}</td>
                    <td>{{ $docType->title }}</td>
                    <td>
                        {{ $docType->price }}
                    </td>
                    <td>{{ $currencies[$docType->currency] ?? $docType->currency }}</td>


                    <td>
                        <a href="{{ route('documents.edit', $docType->id) }}" class="btn btn-sm btn-warning">Edit</a>

                        <form action="{{ route('documents.destroy', $docType->id) }}" method="POST" style="display:inline-block;">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-danger" onclick="return confirm('Are you sure?');">Delete</button>
                        </form>

                        <form action="{{ route('documents.toggle', $docType->id) }}" method="POST" style="display:inline-block;">
                            @csrf
                            @method('PUT')
                            <button type="submit" class="btn btn-sm {{ $docType->enabled ? 'btn-success' : 'btn-secondary' }}">
                                {{ $docType->enabled ? 'Disable Sales' : 'Enable Sales' }}
                            </button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
