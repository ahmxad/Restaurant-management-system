@inject('restaurant', 'App\Models\RestaurantSettings')

<x-layouts::public title="Privacy" description="What this demonstration website stores and why.">
    <x-site.page-header title="Privacy" />

    <x-site.prose>
        <h2>About this page</h2>
        <p>{{ $restaurant->name }} is a fictional restaurant and this website is a portfolio demonstration. This page describes what the software stores today. It is not legal advice, and a real restaurant would need its own reviewed policy.</p>

        <h2>If you only browse</h2>
        <p>The website stores a session record with your IP address, your browser's name and the time of your last visit. It sets one cookie to keep that session and one to protect forms. There is no advertising, no analytics and no tracking by other companies. Fonts and photographs are served from this website.</p>

        <h2>If you place an order</h2>
        <ul>
            <li>Your name and phone number, and your address for a delivery.</li>
            <li>What you ordered, the price, the time and any note you add.</li>
        </ul>
        <p>Orders with the same phone number are kept together as one customer record, so the owner and managers can see what was ordered before. It also holds loyalty points, and a note if staff write one. The website never shows this record to anyone who types a number.</p>
        <p>Your tracking link shows the dishes, the area or table and the last three digits of your phone number to anyone who has it. It never shows your name, address or note.</p>
        <p>Your cart is kept in the session until you order. A placed order stays in the database until the owner of this demonstration deletes it.</p>

        <h2>If you ask for a table</h2>
        <p>Your name, phone number, the size of your party, the time and any note you add. Staff who look after the tables can see it.</p>

        <h2>If you work here and have an account</h2>
        <ul>
            <li>Your name, email address and phone number.</li>
            <li>Your password, stored only as a one-way hash.</li>
            <li>When you start and end work, if you record it.</li>
            <li>Your two-factor and passkey details, if you turn those on.</li>
        </ul>
        <p>You can change your details or delete your account from the profile settings page.</p>

        <h2>What is not collected</h2>
        <p>Payment is in cash only, so the website never asks for card details. Please do not enter real personal information into a demonstration.</p>
    </x-site.prose>
</x-layouts::public>
