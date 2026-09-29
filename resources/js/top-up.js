export default function topUp(wire) {
    return {
        openTopUp() {
            wire.$errors.clear();
            wire.amount = '1000';
            wire.showTopUp = true;
        },
        useQuickAmount(rubles) {
            wire.$errors.clear('amount');
            wire.amount = rubles;
        },
        closeTopUp() {
            wire.showTopUp = false;
        },
    };
}
