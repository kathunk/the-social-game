import './echo'
import sort from '@alpinejs/sort'
import { PushNotifications } from './push-notifications'

// If Alpine is already on window, register immediately.
// Otherwise, wait for Livewire/Flux to boot Alpine.
if (window.Alpine) {
  window.Alpine.plugin(sort)
} else {
  document.addEventListener('alpine:init', () => {
    window.Alpine.plugin(sort)
  })
}

// Fires on every connection, including reconnecting after a drop
window.Echo.connector.pusher.connection.bind('connected', () => {
  window.Livewire?.all()?.forEach(c => c.$wire.$refresh());
});
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'visible') {
    window.Livewire?.all()?.forEach(c => c.$wire.$refresh());
  }
});

// Initialize push notifications
window.pushNotifications = new PushNotifications();