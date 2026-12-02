const reference = document.querySelector('#api-reference');
const endpoints = document.querySelector('#api-endpoints');
const filter = document.querySelector('#api-filter');
const status = document.querySelector('#api-status');
const methods = ['get', 'post', 'put', 'patch', 'delete'];

function element(name, text) {
    const node = document.createElement(name);
    if (text !== undefined) node.textContent = text;
    return node;
}

function field(form, label, input) {
    const wrapper = element('label', label);
    wrapper.append(document.createElement('br'), input);
    form.append(wrapper);
    return input;
}

function resolve(schema, value) {
    const ref = value?.$ref;
    if (!ref || !ref.startsWith('#/')) return value;
    return ref.slice(2).split('/').reduce((node, key) => node?.[key], schema) ?? value;
}

function addRequestForm(panel, schema, operation, parameters, method, path, basePath) {
    const form = element('form');
    const pathInputs = new Map();
    for (const name of path.matchAll(/\{([^}]+)\}/g)) {
        const input = field(form, name[1], element('input'));
        input.required = true;
        pathInputs.set(name[1], input);
    }

    const queryInputs = parameters.filter(parameter => parameter.in === 'query').map(parameter => {
        const input = field(form, parameter.name, element('input'));
        input.required = Boolean(parameter.required);
        return [parameter.name, input];
    });

    const content = operation.requestBody?.content ?? {};
    const jsonSchema = content['application/json']?.schema ?? content['multipart/form-data']?.schema;
    const properties = resolve(schema, jsonSchema)?.properties ?? {};
    let body;
    let file;
    if (jsonSchema) {
        const formats = element('pre', JSON.stringify(resolve(schema, jsonSchema), null, 2));
        const description = element('details');
        description.append(element('summary', 'Request body schema'), formats);
        form.append(description);
        body = field(form, 'Request body (JSON)', element('textarea'));
        body.rows = 5;
        const fileFields = Object.entries(properties).filter(([, property]) => property.format === 'binary');
        if (content['multipart/form-data'] && fileFields.length) {
            file = field(form, fileFields[0][0], element('input'));
            file.type = 'file';
            file.name = fileFields[0][0];
        }
    }

    const submit = element('button', 'Send request');
    const result = element('pre');
    result.hidden = true;
    result.setAttribute('role', 'status');
    form.append(submit, result);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        result.hidden = false;
        submit.disabled = true;
        try {
            const filledPath = path.replace(/\{([^}]+)\}/g, (_, name) => {
                const value = pathInputs.get(name).value;
                if (value === '.' || value === '..') throw new Error('Enter a valid path parameter.');
                return encodeURIComponent(value);
            });
            const url = new URL(basePath + filledPath, window.location.origin);
            if (url.origin !== window.location.origin) throw new Error('The endpoint must be on this site.');
            for (const [name, input] of queryInputs) {
                if (input.value) url.searchParams.append(name, input.value);
            }

            const csrfCookie = document.cookie.split('; ').find(value => value.startsWith('csrftoken='));
            const headers = {
                Accept: 'application/json',
                'X-CSRFToken': csrfCookie
                    ? decodeURIComponent(csrfCookie.slice('csrftoken='.length))
                    : document.querySelector('meta[name="csrf-token"]').content,
            };
            const request = { method: method.toUpperCase(), credentials: 'same-origin', headers };
            if (file?.files.length) {
                const data = new FormData();
                for (const [key, value] of Object.entries(JSON.parse(body.value || '{}'))) {
                    data.append(key, value);
                }
                data.append(file.name, file.files[0]);
                request.body = data;
            } else if (body?.value.trim()) {
                request.body = JSON.stringify(JSON.parse(body.value));
                headers['Content-Type'] = 'application/json';
            }

            const response = await fetch(url, request);
            const text = await response.text();
            let formatted = text;
            try {
                formatted = JSON.stringify(JSON.parse(text), null, 2);
            } catch {
                // Some endpoints return text or an empty body.
            }
            result.textContent = `HTTP ${response.status}\n${formatted}`;
        } catch (error) {
            result.textContent = error.message;
        } finally {
            submit.disabled = false;
        }
    });
    panel.append(form);
}

async function loadReference() {
    const schemaUrl = new URL(reference.dataset.schema, window.location.href);
    const basePath = schemaUrl.pathname.replace(/\/api\/schema\/?$/, '');
    const response = await fetch(schemaUrl, { headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error('Schema request failed.');
    const schema = await response.json();
    const entries = [];
    for (const [path, item] of Object.entries(schema.paths)) {
        for (const method of methods) {
            const operation = item[method];
            if (!operation) continue;
            const details = element('details');
            const summary = element('summary');
            const badge = element('span', method.toUpperCase());
            badge.className = 'method';
            summary.append(badge, document.createTextNode(path));
            details.append(summary);
            details.addEventListener('toggle', () => {
                if (!details.open || details.children.length > 1) return;
                const panel = element('div');
                if (operation.description || operation.summary) {
                    panel.append(element('p', operation.description || operation.summary));
                }
                const responses = Object.entries(operation.responses ?? {})
                    .map(([code, value]) => `${code} ${resolve(schema, value)?.description ?? ''}`);
                if (responses.length) panel.append(element('pre', responses.join('\n')));
                const parameters = [...(item.parameters ?? []), ...(operation.parameters ?? [])]
                    .map(parameter => resolve(schema, parameter));
                addRequestForm(panel, schema, operation, parameters, method, path, basePath);
                details.append(panel);
            });
            entries.push({ details, keywords: `${method} ${path} ${operation.summary ?? ''}`.toLowerCase() });
            endpoints.append(details);
        }
    }

    const applyFilter = () => {
        const term = filter.value.trim().toLowerCase();
        let matches = 0;
        for (const entry of entries) {
            entry.details.hidden = !entry.keywords.includes(term);
            if (!entry.details.hidden) matches++;
        }
        status.textContent = `${matches} endpoints`;
    };
    filter.disabled = false;
    filter.addEventListener('input', applyFilter);
    applyFilter();
}

loadReference().catch(() => {
    status.textContent = 'Could not load the API reference. You can still download the schema.';
});
