{{-- M33.05 Hides boxes the chosen way or rule does not need. Without javascript all stand there. Added by hand (batch 25). --}}
<script>
    (() => {
        const look = () => {
            const of = (name) => document.querySelector(`input[name="${name}"]:checked`)?.value;
            document.querySelectorAll('[data-show-for]').forEach((el) => { el.hidden = ! [of('way'), of('kind')].includes(el.dataset.showFor); });
            document.querySelectorAll('[data-hide-for]').forEach((el) => { el.hidden = of('method') === el.dataset.hideFor; });
            const years = document.querySelector('input[name="years"]');
            if (years) years.closest('div').hidden = of('method') === 'reducing';
        };
        document.addEventListener('change', look);
        look();
    })();
</script>
