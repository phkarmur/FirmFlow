import bundle from 'redoc/bundles/redoc.standalone.js?url';

const container = document.querySelector('#api-reference');
const script = document.createElement('script');
script.src = bundle;
script.addEventListener('load', () => window.Redoc.init(container.dataset.schema, { disableGoogleFont: true }, container));
document.head.append(script);
