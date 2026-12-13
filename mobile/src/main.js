import './styles.css';
import { renderCalendar } from './screens/calendar.js';

const root = document.querySelector('#app');

if (!root) {
  throw new Error('App-Container #app wurde nicht gefunden.');
}

renderCalendar(root);
