const CACHE_NAME = "shivam-student-v1";

const urlsToCache = [
    "/student/",
    "/student/login.php",
    "/student/dashboard.php",
    "/student/assets/css/style.css",
    "/student/assets/js/script.js"
];

// Install
self.addEventListener("install", event => {

    event.waitUntil(

        caches.open(CACHE_NAME).then(cache => {

            return cache.addAll(urlsToCache);

        })

    );

});

// Activate
self.addEventListener("activate", event => {

    event.waitUntil(

        caches.keys().then(keys => {

            return Promise.all(

                keys.map(key => {

                    if(key !== CACHE_NAME){

                        return caches.delete(key);

                    }

                })

            );

        })

    );

});

// Fetch
self.addEventListener("fetch", event => {

    event.respondWith(

        caches.match(event.request).then(response => {

            return response || fetch(event.request);

        })

    );

});