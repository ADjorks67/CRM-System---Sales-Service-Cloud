<section class="form-section">
    <header class="form-section__header">
        <h2>Payment summary</h2>
        <p>Payment entry and review are handled in the Payments workspace.</p>
    </header>
    @include('orders._payments', ['order' => $order, 'depositRequired' => $depositRequired ?? 0])
</section>
