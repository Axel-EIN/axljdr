const HEADERS = { Accept: 'application/json' };

function parse(response) {
    return response.json().catch(() => ({})).then((data) => {
        if (!response.ok) {
            const error = new Error(data.error || 'Erreur du serveur.');
            error.status = response.status;

            throw error;
        }

        return data;
    });
}

export function createApi(baseUrl, csrf, view) {
    const url = (path, params = {}) => {
        const query = new URLSearchParams(view ? { ...params, view } : params).toString();

        return query ? `${baseUrl}/${path}?${query}` : `${baseUrl}/${path}`;
    };

    return {
        state: () => fetch(url('state'), { headers: HEADERS }).then(parse),
        events: (after) => fetch(url('events', { after }), { headers: HEADERS }).then(parse),
        action: (name, body = {}) => fetch(url(name), {
            method: 'POST',
            headers: { ...HEADERS, 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify(body),
        }).then(parse),
    };
}
