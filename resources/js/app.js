import 'bootstrap';
import { Html5Qrcode } from 'html5-qrcode';

window.Html5Qrcode = Html5Qrcode;

document.querySelectorAll('.persian-date[data-date]').forEach((element) => {
    const date = new Date(`${element.dataset.date}T12:00:00`);
    element.textContent = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { year: 'numeric', month: 'long', day: 'numeric' }).format(date);
});
