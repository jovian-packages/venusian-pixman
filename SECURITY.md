# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories; fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Report it privately through GitHub: the **Report a vulnerability** button on this repository's
**Security** tab. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development; before 1.0 there is no response-time commitment.

## Security model

- Pixels are converted by pixman, in C, through ext-pixman. This package parses nothing.
- A frame's memory is read at the address its `PixelMemory` gives, for the size and stride it states, while that `PixelMemory` and its owner are held. A stride that is not a positive multiple of four is never handed to pixman.
- The converted memory is pixman's own image. A frame gives `PixelMemory` with its address; a caller holding it can write anywhere in the frame.
