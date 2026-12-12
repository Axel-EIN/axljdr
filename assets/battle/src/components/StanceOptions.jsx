export default function StanceOptions({ stances }) {
    return Object.entries(stances).map(([key, label]) => <option key={key} value={key}>{label}</option>);
}
