/* PJMC V6 Firebase Cloud Messaging service worker */
importScripts('https://www.gstatic.com/firebasejs/12.19.0/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/12.19.0/firebase-messaging-compat.js');

firebase.initializeApp({
  apiKey: 'AIzaSyClvEv5P_Y6G0Ed_OAvEmmp3J4XUzjS3hY',
  authDomain: 'pjmc-live-chat.firebaseapp.com',
  projectId: 'pjmc-live-chat',
  storageBucket: 'pjmc-live-chat.firebasestorage.app',
  messagingSenderId: '546258760061',
  appId: '1:546258760061:web:6e06c823534dde98721c14'
});

const messaging = firebase.messaging();

messaging.onBackgroundMessage(payload => {
  const d = payload.data || {};
  const title = d.title || 'PJMC Messages';
  const body = d.body || 'New update';
  const url = d.url || '/firebase/firebase_msg.php';
  const tag = d.tag || ('pjmc-' + (d.cid || d.type || Date.now()));

  return self.registration.showNotification(title, {
    body,
    icon: '/assets/images/default-user.png',
    badge: '/assets/images/default-user.png',
    tag,
    renotify: true,
    data: { url, cid: d.cid || '', type: d.type || 'message', messageId: d.messageId || '' }
  });
});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const url = event.notification?.data?.url || '/firebase/firebase_msg.php';
  event.waitUntil((async () => {
    const clientsList = await clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const client of clientsList) {
      try {
        await client.focus();
        await client.navigate(new URL(url, self.location.origin).href);
        return;
      } catch (_) {}
    }
    await clients.openWindow(new URL(url, self.location.origin).href);
  })());
});
