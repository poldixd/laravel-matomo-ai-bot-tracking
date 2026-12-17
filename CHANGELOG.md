# Changelog

All notable changes to `laravel-matomo-ai-bot-tracking` will be documented in this file

## 0.4.0 - 2026-12-17

- Added a publishable `config/matomo-ai-bot-tracking.php` file. Existing `services.matomo` settings remain available as fallbacks.
- Made the HTTP connection and request timeouts configurable with a shared default of 2 seconds per attempt.
- Added configurable attempts and backoff for `TrackAIBotRequest`. By default, the job makes up to 3 attempts with delays of 5 and 10 seconds before retries.

## 0.3.0 - 2026-12-06

- Added configurable `sync`, `queue`, and `defer` tracking delivery modes.
- Added optional queue connection and queue name settings.
- Capture tracking data before scheduling and preserve the original request time for queued delivery.
- Report queued delivery failures to allow Laravel's worker retry policy to apply.
- Require Laravel 11.24+ for the namespaced `Illuminate\Support\defer()` helper.

## 0.2.3 - 2026-12-06

- Updated User Agents

## 0.2.2 - 2026-11-04

- Updated User Agents

## 0.2.1 - 2026-06-01

- Updated User Agents

## 0.2.0 - 2026-05-06

- Replaced DeviceDetector with fast user-agent string matching for AI bot detection.
- Added a monthly workflow to update the AI bot user-agent list via pull request.

## 0.1.0 - 2026-04-22

- Initial release
