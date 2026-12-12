import BreakdownTable from './BreakdownTable';

export default function RecordsTable({ title, columns, records, onPageChange }) {
    const rows = records?.data ?? [];
    const total = records?.total ?? rows.length;
    const currentPage = records?.current_page ?? 1;
    const lastPage = records?.last_page ?? 1;

    return (
        <div>
            <BreakdownTable
                title={title}
                subtitle={total > 0 ? `Showing ${rows.length} of ${total} records` : undefined}
                columns={columns}
                rows={rows}
                emptyTitle="No records found"
                emptyText="No records match the selected filters."
            />
            {records && lastPage > 1 && (
                <div className="reports-pagination">
                    <span>Page {currentPage} of {lastPage}</span>
                    <span className="reports-pagination-controls">
                        <button
                            type="button"
                            onClick={() => onPageChange(currentPage - 1)}
                            disabled={currentPage <= 1}
                        >
                            Previous
                        </button>
                        <button
                            type="button"
                            onClick={() => onPageChange(currentPage + 1)}
                            disabled={currentPage >= lastPage}
                        >
                            Next
                        </button>
                    </span>
                </div>
            )}
        </div>
    );
}
