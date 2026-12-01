import bundle from 'swagger-ui-dist/swagger-ui-bundle.js?url';
import 'swagger-ui-dist/swagger-ui.css';

const container = document.querySelector('#api-reference');
const script = document.createElement('script');
script.src = bundle;
script.addEventListener('load', () => {
    window.SwaggerUIBundle({
        url: container.dataset.schema,
        domNode: container,
        validatorUrl: null,
        requestInterceptor(request) {
            if (new URL(request.url, location.href).origin === location.origin) {
                const csrf = document.cookie.split('; ').find(cookie => cookie.startsWith('csrftoken='));
                request.headers['X-CSRFToken'] = csrf
                    ? decodeURIComponent(csrf.slice('csrftoken='.length))
                    : document.querySelector('meta[name="csrf-token"]').content;
            }
            return request;
        },
    });
});
document.head.append(script);
