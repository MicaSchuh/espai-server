/**
 * This software was created with xprs.
 * Have a look at https://xprs.rocks/ for more details.
 */
package app.espai.dao;

import app.espai.events.ItemChangedEvent;
import app.espai.model.Event;
import app.espai.model.ReservationStatus;
import app.espai.model.ReservationTicket;
import app.espai.model.SeatCategory;
import jakarta.enterprise.context.ApplicationScoped;
import jakarta.inject.Inject;
import jakarta.inject.Named;
import jakarta.transaction.Transactional;
import java.util.HashMap;
import java.util.List;
import java.util.Map;
import rocks.xprs.runtime.db.DataItem;

/**
 * DAO class for reservationTicket
 */
@Named
@ApplicationScoped
public class ReservationTickets extends AbstractReservationTickets {

  @Inject
  private jakarta.enterprise.event.Event<ItemChangedEvent> itemChangeEvent;

  @Override
  @Transactional
  public ReservationTicket save(ReservationTicket value) {

    ItemChangedEvent.Type type = value.getId() == null
            ? ItemChangedEvent.Type.CREATED
            : ItemChangedEvent.Type.UPDATED;

    ReservationTicket result = super.save(value);

    ItemChangedEvent changeEvent = new ItemChangedEvent(result, type);
    itemChangeEvent.fire(changeEvent);

    return result;
  }

  public Map<Event, Map<SeatCategory, Integer>> sumByEventAndCategory(
          List<Event> eventList, List<ReservationStatus> statuses) {

    List<Object[]> rows = em.createQuery(
            "SELECT r.event, sc, SUM(t.amount) "
            + "FROM ReservationTicket t JOIN t.reservation r LEFT JOIN t.seatCategory sc "
            + "WHERE r.event IN :events AND r.status IN :statuses "
            + "GROUP BY r.event, sc", Object[].class)
            .setParameter("events", eventList)
            .setParameter("statuses", statuses)
            .getResultList();

    Map<Event, Map<SeatCategory, Integer>> result = new HashMap<>();
    for (Object[] row : rows) {
      Event event = (Event) row[0];
      SeatCategory category = (SeatCategory) row[1];
      int amount = ((Number) row[2]).intValue();

      result.computeIfAbsent(event, k -> new HashMap<>()).put(category, amount);
    }
    return result;
  }

  @Override
  @Transactional
  public void delete(DataItem value) {

    ItemChangedEvent changeEvent = new ItemChangedEvent(value, ItemChangedEvent.Type.DELETED);
    super.delete(value);
    itemChangeEvent.fire(changeEvent);
  }

}
