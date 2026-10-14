# Captive Portal Roadmap

This document tracks the captive portal work for Limitless ISP Billing. The goal is to build our own subscriber portal experience, using common ISP billing patterns as reference without copying Centipid's wording, branding, layouts, screenshots, or visual identity.

## Guiding Principle

The captive portal is the customer-facing center of the product. Every related integration should support the subscriber flow: discover package, pay or redeem voucher, get connected, receive confirmations, and stay informed before expiry.

## Phase 1: Core Portal Settings

- [x] Add portal branding settings: ISP name, logo, primary color, support phone, support email.
- [ ] Add portal domain settings: active portal URL or subdomain.
- [x] Add portal appearance settings: selectable portal theme/template.
- [x] Add background image upload for supported templates.
- [x] Add portal language setting.
- [x] Add post-purchase redirect URL.
- [x] Add terms and conditions toggle/content for subscriber acceptance.

## Phase 2: Subscriber Portal Experience

- [x] Build the captive portal landing/login page.
- [x] Show available hotspot packages clearly.
- [x] Add voucher code redemption.
- [x] Add phone-number based payment entry.
- [ ] Add receipt or "already paid" lookup flow.
- [x] Add support contact display.
- [ ] Add optional trial access flow, if enabled.
- [x] Add clear success, pending, and failed payment states.
- [ ] Add an expired-account recovery state.

## Phase 3: Hotspot Lifecycle

- [ ] Add setting for when subscription time starts: after successful purchase or on first Wi-Fi login.
- [ ] Add inactive hotspot account pruning options.
- [ ] Add username prefix for auto-generated hotspot users.
- [ ] Add unused voucher expiry setting.
- [ ] Ensure account expiry is enforced consistently on MikroTik.
- [ ] Ensure voucher redemption creates/updates the correct hotspot account.

## Phase 4: Payments

- [x] Prioritize M-Pesa STK payment support.
- [ ] Add manual/bank payment option only if needed.
- [ ] Add payment gateway configuration screen.
- [ ] Add one active gateway rule where appropriate.
- [ ] Preserve saved credentials when switching gateways.
- [x] Connect successful payments to portal account activation.
- [x] Connect failed or pending payments to clear subscriber-facing portal states.

## Phase 5: Messaging

- [ ] Add SMS provider configuration.
- [ ] Add active SMS provider selection.
- [ ] Add test SMS action.
- [ ] Add editable SMS templates with variables.
- [ ] Add payment receipt template.
- [ ] Add voucher delivery template.
- [ ] Add expiry notice template.
- [ ] Add pre-expiry reminder template.
- [ ] Add bundle/FUP warning template, if data bundles are supported.
- [ ] Add optional WhatsApp provider configuration.
- [ ] Add SMTP/email configuration for transactional email.

## Phase 6: Router Integration

- [ ] Generate or update MikroTik hotspot files from portal settings.
- [ ] Sync captive portal assets to configured routers.
- [ ] Configure portal redirect behavior.
- [ ] Activate hotspot users after payment or voucher redemption.
- [ ] Disconnect or restrict expired users.
- [ ] Add router sync status and retry handling.

## Phase 7: Operator Alerts

- [ ] Add router offline/online alerts.
- [ ] Add alert recipient phone numbers.
- [ ] Add optional WhatsApp preference for alerts.
- [ ] Add outage compensation setting.
- [ ] Credit affected subscribers when outage compensation is enabled.
- [ ] Add daily sales summary email or SMS report.

## Phase 8: Admin UX

- [x] Add a dedicated Captive Portal settings page.
- [ ] Add live mobile preview for selected theme.
- [x] Add validation for URLs, colors, image size, and uploaded file types.
- [ ] Add stricter international phone-number validation.
- [ ] Add save/test actions for portal, payments, SMS, and router sync.
- [ ] Add clear empty states for missing payment gateway, SMS provider, or router connection.
- [ ] Add audit-friendly status messages for configuration changes.

## Originality Rules

- [ ] Use our own headings, helper text, labels, and default messages.
- [ ] Use our own theme names and visual direction.
- [ ] Do not reuse Centipid screenshots, mockups, icons, or branded domains.
- [ ] Do not copy their exact sidebar structure, spacing, colors, or typography.
- [ ] Treat screenshots as product research only, not as implementation assets.

## First Build Target

Start with a minimum useful captive portal flow:

- [x] Admin can configure portal branding.
- [x] Admin can configure support contact.
- [x] Admin can choose a portal theme.
- [x] Subscriber can view packages.
- [x] Subscriber can redeem a voucher.
- [x] Subscriber can start payment through the configured M-Pesa gateway.
- [x] Subscriber sees success, pending, and failed states.
- [x] RADIUS provisioning is queued after successful activation.
- [x] Complete MikroTik captive-session auto-login after payment (physical lab verified 2026-09-21).
- [ ] Subscriber receives an SMS receipt or voucher message.

## Reliability Work

- [x] Implement lab CHAP handoff after voucher redemption and provisioned payment,
  with a fresh router challenge and fixed server-configured destinations.
- [x] Keep vouchers unused if RADIUS provisioning fails.
- [x] Keep payment polling retryable and distinguish payment confirmation from
  queued RADIUS provisioning.
- [x] Verify the custom portal handoff on the physical MikroTik and then with
  a real Daraja sandbox callback. See `LAB_PORTAL_TEST.md`.

- [x] Persist portal settings as a native object in the tenant data column.
- [x] Recover portal settings saved by the earlier double-encoded implementation.
- [x] Store background images on the public disk in tenant-specific directories.
- [x] Serve tenant images through a host-relative, tenant-aware asset route.
- [x] Rehydrate the settings form from persisted values after every save.
- [x] Clean up replaced and removed tenant background images.
- [x] Store tenant logos publicly in tenant-specific directories and migrate legacy private uploads.
- [x] Render the saved tenant name and logo in both the admin shell and subscriber portal.
- [x] Clean up replaced and removed tenant logo files.
