# Branding

`public/logo.webp` is the client original (1408 x 768, RGB, white background). It is unchanged. `config/branding.php` selects the artwork and accessible brand name. Web layouts use `x-brand` and `x-logo`; document templates use `x-logo` with `document=true` to embed a local PNG without network access. Email templates use the PNG for email-client compatibility and require a publicly reachable APP_URL.

When replacing artwork, update the configuration and intrinsic dimensions in the logo component; regenerate the lossless full-resolution PNG, square padded Apple touch icon, and multi-size ICO without cropping or stretching the artwork. Keep original transparency. Current square icons contain the complete logo with transparent padding.

The root redirects to the shared authentication/portal layouts. There is no separate public marketing website or invoice template. Admin, agent, staff, and KYC screens inherit the shared layout. Receipt, manifest, and report branding is separate from official shipping labels; do not change label templates or barcode services.

Validation: production Vite build; 50 existing tests / 374 assertions; Blade compilation; PDF logo rendering; local Chrome desktop and 400px mobile login previews using an in-memory database. Authenticated portal screens were covered by existing tests rather than live account sessions. Build output follows the existing ignored public/build deployment convention.
