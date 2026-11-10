<section class="form-section">
    <header class="form-section__header">
        <h2>Payments</h2>
        <p>Record cash or Mobile Money. Confirm or reject customer payment claims.</p>
    </header>
    @include('orders._payments', ['order' => $order, 'depositRequired' => $depositRequired ?? 0])
</section>
