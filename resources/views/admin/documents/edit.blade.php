@extends('layouts.app')

@section('content')
    <div class="container">
        <h1>Edit Document Type</h1>
        <form action="{{ route('documents.update', $documentType->id) }}" method="POST">
            @csrf
            @method('PUT')
            <div class="mb-3">
                <label for="main_type" class="form-label">Main Type</label>
                <input type="text" name="main_type" class="form-control" value="{{ $documentType->main_type }}" required>
            </div>
            <div class="mb-3">
                <label for="value" class="form-label">Value</label>
                <input type="text" name="value" class="form-control" value="{{ $documentType->value }}" required>
            </div>
            <div class="mb-3">
                <label for="title" class="form-label">Title</label>
                <input type="text" name="title" class="form-control" value="{{ $documentType->title }}" required>
            </div>
            <div class="mb-3">
                <label for="description" class="form-label">Description</label>
                <textarea name="description" class="form-control" required>{{ $documentType->description }}</textarea>
            </div>
            <div class="mb-3">
                <label for="image_path" class="form-label">Image Path</label>
                <input type="text" name="image_path" class="form-control" value="{{ $documentType->image_path }}" required disabled>
            </div>
            <div class="mb-3">
                <label for="price" class="form-label" >Price</label>
                <input type="number" name="price" class="form-control" value="{{ $documentType->price }}" required disabled>
            </div>
            <div class="mb-3">
                <label for="country" class="form-label">Country</label>
                <select name="country" id="country" class="form-control">
                    <!-- Allow NULL with a 'None' option -->
                    <option value="" {{ is_null($documentType->country) ? 'selected' : '' }}>None</option>
                    <option value="usa" {{ $documentType->country == 'usa' ? 'selected' : '' }}>USA</option>
                    <option value="eu" {{ $documentType->country == 'eu' ? 'selected' : '' }}>EU</option>
                    <option value="italy_greece" {{ $documentType->country == 'italy_greece' ? 'selected' : '' }}>Italy & Greece</option>
                    <option value="uk" {{ $documentType->country == 'uk' ? 'selected' : '' }}>UK</option>
                    <option value="albania" {{ $documentType->country == 'albania' ? 'selected' : '' }}>Albania</option>
                </select>
            </div>
            <div class="form-group">
                <label for="estimate">Processing time (days)</label>
                <input type="number" name="estimate" id="estimate" class="form-control" value="{{ old('estimate', $documentType->estimate ?? '') }}" min="1">
            </div>

            <div class="mb-3">
                <label for="currency" class="form-label">Currency</label>
                <select name="currency" id="currency" class="form-control" disabled>
                    <option value="008" {{ $documentType->currency == '008' ? 'selected' : '' }}>Lekë</option>
                    <option value="978" {{ $documentType->currency == '978' ? 'selected' : '' }}>Euro</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Save</button>
        </form>
    </div>
@endsection
