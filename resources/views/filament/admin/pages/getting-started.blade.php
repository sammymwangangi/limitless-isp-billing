<x-filament-panels::page>
    <x-filament::section heading="Start with one test customer">
        <p>Set up your router and a small test package before moving your customers over. Keep your existing internet connection available during setup.</p>
        <p style="margin-top:0.75rem;">Your customers pay you for internet. Your platform subscription pays for this billing service. These are separate payments.</p>
    </x-filament::section>

    <x-filament::section heading="1. Connect your network">
        <p><strong>Hotspot:</strong> customers join your Wi-Fi and sign in or buy a package.</p>
        <p><strong>PPPoE:</strong> a customer's home router connects using the access username and password you supply.</p>
        <p style="margin-top:0.75rem;">Register your MikroTik under Routers. Add customer equipment, such as a home router, under Devices and link it to the customer and MikroTik.</p>
        <p style="margin-top:0.75rem;"><strong>You need a static public IP</strong> on the MikroTik's internet connection. A dynamic or shared (CGNAT) address will not work. Ask your upstream provider if you are unsure.</p>
        <ol style="list-style:decimal;padding-left:1.5rem;display:grid;gap:0.5rem;margin-top:0.75rem;">
            <li>Register your MikroTik under Routers, then copy its <strong>Registration reference</strong> from the router list.</li>
            <li>Send support the registration reference, the router's static public IP, and its model and RouterOS version.</li>
            <li>Support sends you a certificate file and a setup script by a secure channel. Upload both through WinBox Files and run the script. It adds secure monitoring and points RADIUS at {{ $radiusAddress ? $radiusAddress.' (UDP 1812/1813)' : 'the FastNet RADIUS server' }}. It does not change your WAN or existing customers.</li>
            <li>Click <strong>Test connection</strong> on the router once support confirms your router is approved.</li>
        </ol>
        <p style="margin-top:0.75rem;">Then turn on RADIUS for your service. For <strong>PPPoE</strong>, run <code>/ppp aaa set use-radius=yes accounting=yes interim-update=5m</code>. For <strong>Hotspot</strong>, set <code>use-radius=yes radius-accounting=yes</code> on your hotspot profile and add <code>{{ $portalHost }}</code> to the walled garden so customers can reach your sign-in page. Customers log in with the username and password shown here.</p>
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
