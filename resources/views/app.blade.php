<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#000000">
        <meta name="description" content="Pixera — a considered workspace for your photography studio.">
        <meta name="pixera-storage-enabled" content="{{ config('media.google_drive.enabled') === true ? 'true' : 'false' }}">
        <meta name="pixera-face-recognition-enabled" content="{{ config('face_recognition.enabled') === true ? 'true' : 'false' }}">
        <title>Pixera — Your studio, in focus</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <div id="app" data-runtime-enabled="{{ config('identity.runtime_enabled') ? 'true' : 'false' }}"></div>
        <noscript>Enable JavaScript to use Pixera registration and sign-in.</noscript>
    </body>
</html>
