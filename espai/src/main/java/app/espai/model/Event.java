/**
 * This software was created with xprs.
 * Have a look at https://xprs.rocks/ for more details.
 */

package app.espai.model;

import jakarta.persistence.Entity;
import jakarta.persistence.Transient;
import java.time.LocalDateTime;
import java.util.Comparator;

/**
 * Model class for event
 */
@Entity
public class Event extends AbstractEvent {

  private static final long serialVersionUID = 1L;

  @Transient
  private transient LocalDateTime startDateTime;

  @Transient
  private transient LocalDateTime endDateTime;

  public LocalDateTime getStartDateTime() {

    if (startDateTime == null) {
      startDateTime = LocalDateTime.of(getDate(), getTime());
    }
    return startDateTime;
  }

  public int getCapacity() {
    if (this.getTicketLimit() != null) {
      return this.getTicketLimit();
    } else if (this.getHall() != null) {
      return this.getHall().getCapacity();
    } else {
      return -1;
    }
  }
  
  public ReservationForm getEffectiveReservationForm() {
    if (getReservationForm() != null) {
      return getReservationForm();
    }
    
    return getSeason().getDefaultReservationForm();
  }
  
  public static final Comparator<Event> DEFAULT_ORDER = new Comparator<>() {

    @Override
    public int compare(Event o1, Event o2) {
      String order1 = LocalDateTime.of(o1.getDate(), o1.getTime()).toString();
      if (o1.getParentEvent() != null) {
        order1 += "-" + String.valueOf(o1.getParentEvent().getId());
      }
      order1 += "-" + String.valueOf(o1.getId());

      String order2 = LocalDateTime.of(o2.getDate(), o2.getTime()).toString();
      if (o2.getParentEvent() != null) {
        order2 += "-" + String.valueOf(o2.getParentEvent().getId());
      }
      order2 += "-" + String.valueOf(o2.getId());

      return String.CASE_INSENSITIVE_ORDER.compare(order1, order2);
    }
  };
}