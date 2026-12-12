(function () {
    const bar = document.getElementById('live-battle-bar');

    if (!bar) {
        return;
    }

    function refresh() {
        if (document.hidden) {
            return;
        }

        fetch(bar.dataset.url, { headers: { 'Accept': 'application/json' } })
            .then(function (response) { return response.ok ? response.json() : Promise.reject(response); })
            .then(function (live) {
                bar.hidden = !live;

                if (live) {
                    bar.href = live.url;
                    bar.classList.toggle('spectator', !live.participant);
                    bar.querySelector('.live-battle-title').textContent = live.title;
                    bar.querySelector('.live-battle-label').textContent = live.label;
                }
            })
            .catch(function () {});
    }

    setInterval(refresh, 30000);
})();
