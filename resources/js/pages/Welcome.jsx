import { Head } from '@inertiajs/react';

export default function Welcome() {
    return (
        <>
            <Head title="Welcome" />
            <main className="container min-vh-100 d-flex align-items-center py-5">
                <div className="row justify-content-center w-100">
                    <div className="col-md-9 col-lg-7">
                        <section className="card border-0 shadow-sm">
                            <div className="card-body p-4 p-md-5">
                                <span className="badge text-bg-primary mb-3">SmartCRM</span>
                                <h1 className="h2 fw-semibold">React and Inertia are ready</h1>
                                <p className="text-body-secondary mb-0">
                                    Your Laravel application is serving this page through Inertia and React.
                                </p>
                            </div>
                        </section>
                    </div>
                </div>
            </main>
        </>
    );
}
