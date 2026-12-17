import SwaggerUI from 'swagger-ui-dist/swagger-ui-bundle.js';
import 'swagger-ui-dist/swagger-ui.css';

SwaggerUI({
    dom_id: '#swagger',
    url: document.querySelector('#swagger').dataset.schema,
    validatorUrl: null,
    requestInterceptor(request) {
        if (new URL(request.url, location.href).origin === location.origin) {
            request.headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
        }
        return request;
    }
});
