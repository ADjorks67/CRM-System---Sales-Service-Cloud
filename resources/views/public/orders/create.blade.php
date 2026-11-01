<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Order from {{ $shop->name }} — Relata</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[var(--navy)] text-[var(--text)] antialiased">
    <main class="mx-auto max-w-lg px-4 py-8">
        <p class="text-sm text-[var(--accent)]">{{ $shop->name }}</p>
        <h1 class="mt-2 text-2xl font-semibold">Place a print order</h1>
        <p class="mt-2 text-sm text-[var(--text-secondary)]">No account needed. Tell us what you need and when you hope to collect it. The shop will confirm the price and time.</p>

        <form method="post" action="{{ route('public.orders.store', $shop->slug) }}" enctype="multipart/form-data" class="mt-8 space-y-4">
            @csrf

            {{-- Honeypot --}}
            <div class="hidden" aria-hidden="true">
                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>

            <div>
                <label class="mb-1 block text-sm" for="name">Your name <span class="text-[var(--error)]">*</span></label>
                <input id="name" name="name" value="{{ old('name') }}" required class="min-h-11 w-full rounded-[var(--radius-sm)] border border-[var(--border)] bg-[var(--surface)] px-3">
                @error('name')<p class="mt-1 text-sm text-[var(--error)]">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="mb-1 block text-sm" for="phone">Phone number <span class="text-[var(--error)]">*</span></label>
                <input id="phone" name="phone" value="{{ old('phone') }}" required class="min-h-11 w-full rounded-[var(--radius-sm)] border border-[var(--border)] bg-[var(--surface)] px-3" placeholder="0241234567">
                <p class="mt-1 text-xs text-[var(--text-muted)]">So the shop can reach you about this job.</p>
                @error('phone')<p class="mt-1 text-sm text-[var(--error)]">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="mb-1 block text-sm" for="job_type">What do you need? <span class="text-[var(--error)]">*</span></label>
                <select id="job_type" name="job_type" required class="min-h-11 w-full rounded-[var(--radius-sm)] border border-[var(--border)] bg-[var(--surface)] px-3">
                    @foreach ([
                        'document_printing' => 'Document printing (A4 / A3 pages)',
                        'photocopy' => 'Photocopying',
                        'business_cards' => 'Business cards',
                        'flyers' => 'Flyers',
                        'banner' => 'Banner or poster',
                        'tshirt' => 'T-shirt printing',
                        'invitations' => 'Invitations',
                        'design' => 'Graphic design help',
                        'other' => 'Something else',
                    ] as $value => $label)
                        <option value="{{ $value }}" @selected(old('job_type') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('job_type')<p class="mt-1 text-sm text-[var(--error)]">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="mb-1 block text-sm" for="quantity">How many? <span class="text-[var(--error)]">*</span></label>
                <input id="quantity" type="number" min="1" name="quantity" value="{{ old('quantity', 1) }}" required class="min-h-11 w-full rounded-[var(--radius-sm)] border border-[var(--border)] bg-[var(--surface)] px-3">
                @error('quantity')<p class="mt-1 text-sm text-[var(--error)]">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="mb-1 block text-sm" for="instructions">Anything else we should know?</label>
                <textarea id="instructions" name="instructions" rows="4" class="w-full rounded-[var(--radius-sm)] border border-[var(--border)] bg-[var(--surface)] px-3 py-2">{{ old('instructions') }}</textarea>
            </div>

            <div>
                <label class="mb-1 block text-sm" for="requested_deadline_at">When do you hope to collect?</label>
                <input id="requested_deadline_at" type="datetime-local" name="requested_deadline_at" value="{{ old('requested_deadline_at') }}" class="min-h-11 w-full rounded-[var(--radius-sm)] border border-[var(--border)] bg-[var(--surface)] px-3">
                <p class="mt-1 text-xs text-[var(--text-muted)]">This is a request only. The shop confirms the promised time.</p>
            </div>

            <div>
                <label class="mb-1 block text-sm" for="files">Artwork or files (optional)</label>
                <input id="files" type="file" name="files[]" multiple class="block w-full text-sm">
                <p class="mt-1 text-xs text-[var(--text-muted)]">PDF, Word, images, or design files. Up to 20 MB each.</p>
                @error('files.*')<p class="mt-1 text-sm text-[var(--error)]">{{ $message }}</p>@enderror
            </div>

            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="consent" value="1" class="mt-1" required @checked(old('consent'))>
                <span>I agree that {{ $shop->name }} may use my details and files to complete this order.</span>
            </label>
            @error('consent')<p class="text-sm text-[var(--error)]">{{ $message }}</p>@enderror

            <button type="submit" class="btn btn-primary min-h-11 w-full">Submit order</button>
        </form>
    </main>
</body>
</html>
