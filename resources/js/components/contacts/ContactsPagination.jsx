import Icon from '../dashboard/Icon';

export default function ContactsPagination({ page, pageCount, pageSize, totalCount, itemLabel, onPageChange }) {
    const firstItem = totalCount === 0 ? 0 : (page - 1) * pageSize + 1;
    const lastItem = Math.min(page * pageSize, totalCount);

    return (
        <footer className="contacts-table-footer">
            <span>Showing <strong>{firstItem}-{lastItem}</strong> of <strong>{totalCount}</strong> {itemLabel}</span>
            <nav className="contacts-pagination" aria-label={`${itemLabel} pagination`}>
                <button
                    type="button"
                    className="contacts-page-button contacts-page-arrow"
                    aria-label="Previous page"
                    disabled={page <= 1}
                    onClick={() => onPageChange(page - 1)}
                >
                    <Icon name="chevronDown" size={15} className="contacts-chevron-previous" />
                </button>
                {Array.from({ length: pageCount }, (_, index) => index + 1).map((pageNumber) => (
                    <button
                        type="button"
                        key={pageNumber}
                        className={`contacts-page-button${pageNumber === page ? ' is-active' : ''}`}
                        aria-current={pageNumber === page ? 'page' : undefined}
                        onClick={() => onPageChange(pageNumber)}
                    >
                        {pageNumber}
                    </button>
                ))}
                <button
                    type="button"
                    className="contacts-page-button contacts-page-arrow"
                    aria-label="Next page"
                    disabled={page >= pageCount}
                    onClick={() => onPageChange(page + 1)}
                >
                    <Icon name="chevronDown" size={15} className="contacts-chevron-next" />
                </button>
            </nav>
        </footer>
    );
}
