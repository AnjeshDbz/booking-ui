{{-- Success / error flash plus validation errors that belong to the page (not to the booking modal). --}}
@if(session('success'))
    <div class="alert alert-success" role="status">
        <i data-lucide="check-circle-2"></i>
        <span>{{ session('success') }}</span>
        <button type="button" class="x" aria-label="Dismiss"><i data-lucide="x"></i></button>
    </div>
@endif
@if(session('error'))
    <div class="alert alert-error" role="alert">
        <i data-lucide="alert-circle"></i>
        <span>{{ session('error') }}</span>
        <button type="button" class="x" aria-label="Dismiss"><i data-lucide="x"></i></button>
    </div>
@endif
@if($errors->any() && !old('_form') && !old('_sform'))
    <div class="alert alert-error" role="alert">
        <i data-lucide="alert-circle"></i>
        <div>
            @if($errors->count() === 1)
                {{ $errors->first() }}
            @else
                Please fix the following:
                <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            @endif
        </div>
        <button type="button" class="x" aria-label="Dismiss"><i data-lucide="x"></i></button>
    </div>
@endif
