# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-08

### Added

- `Ups::fake()` with `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()`,
  `assertShipmentCreated()`, `assertShipmentVoided()` and `assertLabelRequested()` for application tests.
- Status tracking by polling: `ups:track` command, optional tracking number resolver and the
  `ShipmentStatusChanged` event (`ups.tracking`).
- Optional request logging to a log channel without bodies or credentials (`ups.log.channel`).
- `ups:ping` alias of `ups:check` and a UPS section in `php artisan about`.

### Changed

- Retries use `ups.retry.attempts` (total attempts, default 3) and `ups.retry.sleep` (default 200 ms, doubled for
  every next retry) and also cover HTTP 429 and token requests. The `retries` and `retry_delay` keys of previously
  published configuration files are still honoured.

## [1.0.0] - 2026-11-04

### Added

- OAuth 2.0 client credentials with cached tokens for the CIE and production environments.
- Shipment builder (Shipping API v2409) with references, declared value, COD, Saturday delivery, UPS Access Point
  delivery, negotiated rates, payer options, commercial invoice and paperless documents; decoded labels and forms.
- Void shipments or packages, label recovery (including PDF).
- Rating (Rate and Shop), tracking by number or reference with typed events, address validation, Access Point
  locator, on-call pickups, paperless document upload, attachment and deletion.
- Named connections and runtime credentials, Laravel events, `ups:check` command.
