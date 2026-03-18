# Changelog — NowPost Click & Collect for Magento 2

All notable changes to this project will be documented in this file.

## [0.0.1] — 2026-02-27

### Added

- **Pickup Point Selection**: Customers can select a NowPost pickup point directly in the checkout shipping step using an interactive map widget
- **Interactive Map Widget**: Powered by NowPost Maps — displays nearby pickup points with live availability
- **Dynamic Shipping Fee**: Automatically calculated and applied based on the selected pickup point
- **Order Synchronization**: Orders are automatically sent to the NowPost API on completion
- **Admin Visibility**: Pickup point details and synchronization status displayed in the order admin view
- **Email Integration**: Pickup location included in order confirmation emails
- **Validation**: Enforces pickup point selection before payment (configurable)
- **Phone Number Formatting**: E.164 phone number normalization for API compatibility
- **Cart Change Handling**: Clears pickup selection when cart items are modified
- **Configuration Options**: Customizable widget branding (accent color, logo, map marker, zoom level)
- **Environment Support**: Toggle between staging and production API environments
- **Build Script**: Automated module packaging for manual installation

### Requirements

- Magento 2.4.6 or higher
- PHP 8.1 or higher
- NowPost API account with valid token
