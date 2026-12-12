export default function Journal({ log }) {
    return (
        <section className="battle-journal">
            <h2>Journal</h2>
            <ol>
                {log.map((line) => <li key={line.id} className={`tone-${line.tone}`}>{line.text}</li>)}
            </ol>
        </section>
    );
}
