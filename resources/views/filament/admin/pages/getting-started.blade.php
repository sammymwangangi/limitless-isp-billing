<x-filament-panels::page>
    <x-filament::section heading="Start with one test customer">
        <p>Set up your router and a small test package before moving your customers over. Keep your existing internet connection available during setup.</p>
        <p style="margin-top:0.75rem;">Your customers pay you for internet. Your platform subscription pays for this billing service. These are separate payments.</p>
    </x-filament::section>

    <x-filament::section heading="1. Connect your network">
        <p><strong>Hotspot:</strong> customers join your Wi-Fi and sign in or buy a package.</p>
        <p><strong>PPPoE:</strong> a customer's home router connects using the access username and password you supply.</p>
        <p style="margin-top:0.75rem;">Register your MikroTik under Routers. Add customer equipment, such as a home router, under Devices and link it to the customer and MikroTik.</p>
        <p style="margin-top:0.75rem;">Saving a router does not establish a connection. For a hosted installation, arrange the secure router connection with your installer or support before continuing. A local address such as 192.168.88.1 alone will not connect your router to the hosted service.</p>
        <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-top:1rem;">
            <x-filament::button tag="a" :href="$links['routers']">Register router</x-filament::button>
            <x-filament::button tag="a" :href="$links['devices']" color="gray">Customer devices</x-filament::button>
        </div>
    </x-filament::section>

    <x-filament::section heading="2. Create a package and test customer">
        <p>Choose a speed, duration and price. Use one test customer to check that they can connect, browse and receive the speed you selected.</p>
        <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-top:1rem;">
            <x-filament::button tag="a" :href="$links['packages']">Internet packages</x-filament::button>
            <x-filament::button tag="a" :href="$links['customers']" color="gray">Customers</x-filament::button>
            <x-filament::button tag="a" :href="$links['portal']" color="gray">Hotspot sign-in page</x-filament::button>
        </div>
    </x-filament::section>

    <x-filament::section heading="3. Check subscriber payments">
        <p>Configure your ISP's M-Pesa account. A successful connection check verifies API access; complete a test purchase to check payment confirmation and internet activation too.</p>
        <p style="margin-top:0.75rem;">Check the amount before approving a prompt. If the payment is pending, check its status before trying again.</p>
        <div style="margin-top:1rem;"><x-filament::button tag="a" :href="$links['payments']">Set up M-Pesa</x-filament::button></div>
    </x-filament::section>

    <x-filament::section heading="4. Verify service before launch">
        <ol style="list-style:decimal;padding-left:1.5rem;display:grid;gap:0.65rem;">
            <li>With mobile data off, connect the test device and open a new website.</li>
            <li>Check the package speed and confirm the customer's usage is recorded.</li>
            <li>Disconnect and reconnect with the same credentials. The expiry time should not restart.</li>
            <li>At package expiry, confirm internet stops and the expired account cannot reconnect.</li>
            <li>Renew through a payment and confirm access returns with a new expiry.</li>
            <li>Arrange a restart test with your installer and confirm fresh logins work after recovery.</li>
        </ol>
        <p style="margin-top:1rem;">The setup checklist records saved settings. It does not certify these service tests. Keep the results from your test customer and resolve failures before moving other customers over.</p>
    </x-filament::section>
</x-filament-panels::page>
