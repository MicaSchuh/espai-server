/**
 * This software was created with xprs.
 * Have a look at https://xprs.rocks/ for more details.
 */
package app.espai.dao;

import app.espai.events.ItemChangedEvent;
import app.espai.filter.EventFilter;
import app.espai.filter.ReservationFilter;
import app.espai.model.Event;
import app.espai.model.Production;
import app.espai.model.ProductionType;
import app.espai.model.Reservation;
import app.espai.model.Season;
import jakarta.enterprise.context.ApplicationScoped;
import jakarta.inject.Inject;
import jakarta.inject.Named;
import jakarta.persistence.TypedQuery;
import jakarta.transaction.Transactional;
import java.time.LocalDate;
import java.util.List;

/**
 * DAO class for event
 */
@Named
@ApplicationScoped
public class Events extends AbstractEvents {

  @Inject
  private Reservations reservations;

  @Inject
  private jakarta.enterprise.event.Event<ItemChangedEvent> itemChangeEvent;

  public List<Event> listById(List<Long> ids) {
    TypedQuery<Event> query = em.createQuery(
            "SELECT e FROM Event e "
            + "WHERE e.id IN :ids",
            Event.class);

    query.setParameter("ids", ids);

    return query.getResultList();
  }

  public List<Event> listByProduction(Production production) {
    TypedQuery<Event> query = em.createQuery(
            "SELECT e FROM Event e "
            + "WHERE e.production.production = :production",
            Event.class);

    query.setParameter("production", production);

    return query.getResultList();
  }

  public List<Production> listDistinctProductions(Season season,
          ProductionType productionType, LocalDate since) {

    StringBuilder queryBuilder = new StringBuilder(
            "SELECT DISTINCT e.production.production FROM Event e "
            + "WHERE e.season = :season AND e.parentEvent IS NULL ");

    if (productionType != null) {
      queryBuilder.append("AND e.production.production.productionType = :productionType ");
    }

    if (since != null) {
      queryBuilder.append("AND e.hidden = :hidden AND e.date > :since");
    }

    TypedQuery<Production> query = em.createQuery(queryBuilder.toString(), Production.class);
    query.setParameter("season", season);
    query.setParameter("hidden", false);

    if (productionType != null) {
      query.setParameter("productionType", productionType);
    }

    if (since != null) {
      query.setParameter("since", since);
    }

    List<Production> productionList = query.getResultList();
    productionList.sort(Production.DEFAULT_ORDER);

    return productionList;
  }

  public boolean hasChildEvents(Event event) {
    TypedQuery<Event> query = em.createQuery(
            "SELECT e FROM Event e WHERE e.parentEvent = :event",
            Event.class);

    query.setParameter("event", event);

    return !query.getResultList().isEmpty();
  }

  @Override
  @Transactional
  public Event save(Event value) {

    ItemChangedEvent.Type type = value.getId() == null
            ? ItemChangedEvent.Type.CREATED
            : ItemChangedEvent.Type.UPDATED;

    Event result = super.save(value);

    ItemChangedEvent changeEvent = new ItemChangedEvent(result, type);
    itemChangeEvent.fire(changeEvent);

    return result;
  }

  @Transactional
  public void delete(Event event) {

    // delete child events
    EventFilter childEventFilter = new EventFilter();
    childEventFilter.setParentEvent(event);
    List<Event> childEventList = list(childEventFilter).getItems();
    for (Event e : childEventList) {
      delete(e);
    }

    // delete reservations
    ReservationFilter reservationFilter = new ReservationFilter();
    reservationFilter.setEvent(event);

    List<Reservation> reservationList = reservations.list(reservationFilter).getItems();
    for (Reservation r : reservationList) {
      reservations.delete(r);
    }

    // delete event
    ItemChangedEvent changeEvent = new ItemChangedEvent(event, ItemChangedEvent.Type.DELETED);
    super.delete(event);
    itemChangeEvent.fire(changeEvent);
  }

}
