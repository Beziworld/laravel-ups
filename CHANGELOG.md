# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- OAuth 2.0 client credentials with cached tokens for the CIE and production environments.
- Shipment builder (Shipping API v2409) with references, declared value, COD, Saturday delivery, UPS Access Point
  delivery, negotiated rates, payer options, commercial invoice and paperless documents; decoded labels and forms.
- Void shipments or packages, label recovery (including PDF).
- Rating (Rate and Shop), tracking by number or reference with typed events, address validation, Access Point
  locator, on-call pickups, paperless document upload, attachment and deletion.
- Named connections and runtime credentials, Laravel events, `ups:check` command.
