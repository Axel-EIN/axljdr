const Flash = (function () {
    function bind(flash) {
        const timer = flash.querySelector('[data-flash-timer]');

        function dismiss() {
            flash.classList.add('leaving');
        }

        flash.addEventListener('animationend', function (event) {
            if (event.target === flash && event.animationName === 'flash-leave') flash.remove();
        });

        timer.addEventListener('animationend', dismiss);
        flash.querySelector('[data-flash-close]').addEventListener('click', dismiss);
    }

    document.querySelectorAll('[data-flash]').forEach(bind);

    return { bind: bind };
})();
