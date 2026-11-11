# Third-party code

## qrcode-generator (public/assets/vendor/qrcode.js)

Version 2.0.4, copied unchanged from the npm package `qrcode-generator`.

Copyright (c) 2009 Kazuhiko Arase, <http://www.d-project.com/>
Licensed under the MIT license: <http://www.opensource.org/licenses/mit-license.php>

The word "QR Code" is a registered trademark of DENSO WAVE INCORPORATED.

MIT licence text:

Permission is hereby granted, free of charge, to any person obtaining a copy of this software and associated documentation files (the "Software"), to deal in the Software without restriction, including without limitation the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software, and to permit persons to whom the Software is furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.

## jsQR (public/assets/vendor/jsQR.js)

Version 1.4.0, copied unchanged from the npm package `jsqr`. Copyright (c) Cosmo Wolfe. Licensed under the Apache License 2.0 (https://www.apache.org/licenses/LICENSE-2.0). Reads the QR badges shown to the entrance camera.

## @vladmandic/face-api (public/assets/vendor/faceapi/)

Version 1.7.15, `dist/face-api.js` copied unchanged, with three model files from the same package (`tiny_face_detector`, `face_landmark_68_tiny`, `face_recognition`). Copyright (c) Vladimir Mandic, a fork of face-api.js by Vincent Mühler. Licensed under the MIT licence (same text as above). Includes TensorFlow.js (Apache License 2.0, Google LLC). Finds a face and turns it into a 128-number template.

## MediaPipe Tasks Vision (public/assets/vendor/mediapipe/)

Version 0.10.21 of `@mediapipe/tasks-vision`: `vision_bundle.mjs` (saved as `vision_bundle.js`, the source-map comment removed) and `wasm/vision_wasm_internal.{js,wasm}`; plus the Google model `hand_landmarker.task` (float16, version 1). Copyright Google LLC, Apache License 2.0. Finds the 21 points of a hand.

Faces and hands are processed in the browser, offline: no picture is sent to any outside service.
