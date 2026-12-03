@extends('legal.layout')

@section('title', 'Data requests')
@section('eyebrow', 'Legal')
@section('heading', 'Export & delete procedures')

@section('sections')
    <section>
        <ol class="list-decimal space-y-3 pl-5">
            <li>Customers should contact the shop that took their order first — the shop controls their customer records.</li>
            <li>Shop owners can export customer and order lists from the Customers / Orders screens (CSV export arrives in Growth; until then use platform support).</li>
            <li>Platform support can purge a tenant after written owner confirmation. Artwork older than retention is removed by the nightly <code>relata:retention-cleanup</code> job.</li>
        </ol>
    </section>
    <section>
        <p>See also the <a class="text-[var(--accent)] underline" href="{{ route('legal.privacy') }}">Privacy Policy</a> and the <a class="text-[var(--accent)] underline" href="{{ route('legal.terms') }}">Terms of Use</a>.</p>
    </section>
@endsection
