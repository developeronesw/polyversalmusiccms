# Approved branding integration

The locked login and Release & Campaign Studio reference use the original Polyversal logo and Marq Vell campaign artwork. The application supports both image uploads at initial setup or Global Settings. The approved artwork is intentionally not committed to the public source repository. Use the privately supplied branding pack; it contains the exact compressed image bytes embedded in the approved login HTML.

- Logo: polyversal-approved-logo.jpg (SHA-256 a2188ec2e3488d8c8f2a63e8806c6a59d93e8ca58fb5ad8cd4544de6681dbbc5)
- Login image: polyversal-approved-login-campaign.jpg (SHA-256 55871dac3cad16ed24a7ab70b95852a772f20f786a305759544963e13beb8706)

The Vue shell keeps the two-column login, burgundy/obsidian/gold palette, compact sidebar, SVG icons, tab strip and two-column Campaign Studio layout. Real campaign and analytics rows will be populated by subsequent modules, never by fictional demo data. Browser tests use synthetic image fixtures, check responsive overflow and capture screenshots. Pixel-perfect verification using the original artwork remains a private acceptance review, not a claim of screenshot equality.
