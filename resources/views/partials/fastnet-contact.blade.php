<section class="section container contact-section" id="contact" aria-labelledby="contact-heading">
    <div class="contact-heading">
        <p class="eyebrow">LET’S TALK</p>
        <h2 id="contact-heading">Talk to the Fastnet team.</h2>
        <p>Questions about setup, pricing or your ISP? We’re here to help.</p>
    </div>
    <div class="contact-layout">
        <div class="contact-info">
            <span class="contact-badge">GET IN TOUCH</span>
            <h3>A conversation.<br>A clearer next step.</h3>
            <p>Tell us about your network and what you need. Reach either of us by phone or WhatsApp, or send us an email.</p>
            <div class="contact-channels">
                @foreach (config('contact.phones') as $phone)
                    <div class="contact-channel">
                        <span class="contact-icon" aria-hidden="true">↗</span>
                        <div>
                            <a class="contact-number" href="tel:{{ $phone['international'] }}">{{ $phone['display'] }}</a>
                            <a class="contact-whatsapp" href="https://wa.me/{{ ltrim($phone['international'], '+') }}">Chat on WhatsApp ↗</a>
                        </div>
                    </div>
                @endforeach
                <div class="contact-channel">
                    <span class="contact-icon" aria-hidden="true">@</span>
                    <div><span class="contact-channel-label">Email</span><a class="contact-email" href="mailto:{{ config('contact.email') }}">{{ config('contact.email') }}</a></div>
                </div>
            </div>
        </div>
        <div class="contact-form-wrap">
            <form id="contact-form" aria-describedby="contact-form-help" hidden>
                <div class="contact-fields">
                    <div><label for="contact-name">Name</label><input id="contact-name" name="name" placeholder="Your name" autocomplete="name" required maxlength="100"></div>
                    <div><label for="contact-email">Email</label><input id="contact-email" name="email" type="email" placeholder="you@example.com" autocomplete="email" required maxlength="254"></div>
                    <div><label for="contact-phone">Phone <span>(optional)</span></label><input id="contact-phone" name="phone" type="tel" placeholder="Your phone number" autocomplete="tel" maxlength="30"></div>
                    <div><label for="contact-interest">Interest</label><select id="contact-interest" name="interest" required><option value="">Select a topic</option><option>Hotspot only</option><option>PPPoE only</option><option>Fullstack</option><option>Setup & onboarding</option><option>Billing & payments</option><option>General enquiry</option></select></div>
                    <div class="contact-field-full"><label for="contact-message">Message</label><textarea id="contact-message" name="message" placeholder="Tell us a little about your ISP and how we can help." rows="5" required maxlength="2000"></textarea></div>
                    <div class="contact-field-full"><label for="contact-recipient">Send to</label><select id="contact-recipient" name="recipient" required>
                        @foreach (config('contact.phones') as $phone)
                            <option value="{{ ltrim($phone['international'], '+') }}">WhatsApp · {{ $phone['display'] }}</option>
                        @endforeach
                    </select></div>
                </div>
                <button type="submit" class="button contact-submit">Continue on WhatsApp <span aria-hidden="true">↗</span></button>
                <p id="contact-form-help" class="contact-form-help">Opens WhatsApp with your message ready to send. You can review it before sending.</p>
            </form>
            <noscript><h3>Let’s start a conversation.</h3><p>Use either WhatsApp link or the email address to send us your enquiry.</p></noscript>
        </div>
    </div>
</section>
