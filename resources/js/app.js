import 'bootstrap';
import { Html5Qrcode } from 'html5-qrcode';
import './invitation-editor';

window.Html5Qrcode = Html5Qrcode;

document.querySelectorAll('.persian-date[data-date]').forEach((element) => {
    const date = new Date(`${element.dataset.date}T12:00:00`);
    element.textContent = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { year: 'numeric', month: 'long', day: 'numeric' }).format(date);
});

document.querySelectorAll('[data-persian-number]').forEach((element) => {
    const value = Number(element.textContent.trim());
    if (Number.isFinite(value)) {
        element.textContent = new Intl.NumberFormat('fa-IR').format(value);
    }
});
