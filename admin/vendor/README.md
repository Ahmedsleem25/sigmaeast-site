# Third-party libraries (served only to the signed-in dashboard)

Used in the browser to read a client's commercial registration document (text and QR code). Nothing here sends data anywhere.

| Library | Version | Source | License | npm integrity |
|---|---|---|---|---|
| PDF.js (`pdfjs-dist`), files `pdfjs/pdf.min.js` and `pdfjs/pdf.worker.min.js` (renamed from `.mjs`), `pdfjs/cmaps`, `pdfjs/wasm` (OpenJPEG and JBIG2 decoders only) | 6.5.438 | https://github.com/mozilla/pdf.js (Mozilla), npm `pdfjs-dist` | Apache-2.0 (`pdfjs/LICENSE`, decoder licenses in `pdfjs/wasm`) | sha512-vg8Pw1x+AFKy4AMDvhuWl5cOYV8d698UoEANoFFhc79hqXDnZQqnOXoxw3HG907WHOg1JYOvLhP756boddFxpA== |
| jsQR, file `jsqr/jsQR.js` | 1.4.0 | https://github.com/cozmo/jsQR, npm `jsqr` | Apache-2.0 (`jsqr/LICENSE`) | sha512-dxLob7q65Xg2DvstYkRpkYtmKm2sPJ9oFhrhmudT1dZvNFFTlroai3AWSpLey/w5vMcLBXRgOJsbXpdN9HzU/A== |

The files are copied unchanged from the npm packages above.
