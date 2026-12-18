/**
 * This software was created with xprs.
 * Have a look at https://xprs.rocks/ for more details.
 */

package app.espai.model;

import jakarta.persistence.Cacheable;
import jakarta.persistence.Entity;
import java.util.Comparator;

/**
 * Model class for reservationSummary
 */
@Entity
@Cacheable(false)
public class ReservationSummary extends AbstractReservationSummary {

  private static final long serialVersionUID = 1L;
  
  public static final Comparator<ReservationSummary> DEFAULT_ORDER
          = new Comparator<>() {

    @Override
    public int compare(ReservationSummary o1, ReservationSummary o2) {
      long order1;
      long order2;
      
      if (o1.getParentReservation() != null) {
        order1 = (toSortPrefix(o1.getParentReservation().getStatus()) * 100000000000000L) 
                + o1.getParentReservation().getCreateDate().getTime() - 1L;
      } else {
        order1 = (toSortPrefix(o1.getStatus()) * 100000000000000L) 
                + o1.getCreateDate().getTime();
      }
      
      if (o2.getParentReservation() != null) {
        order2 = (toSortPrefix(o2.getParentReservation().getStatus()) * 100000000000000L) 
                + o2.getParentReservation().getCreateDate().getTime() - 1L;
      } else {
        order2 = (toSortPrefix(o2.getStatus()) * 100000000000000L) 
                + o2.getCreateDate().getTime();
      }
      
      long diff = order2 - order1;
      if (diff == 0L) {
        return 0;
      }
      
      return diff > 0L ? 1 : -1;
    }
  };

  private static long toSortPrefix(ReservationStatus status) {
    return switch(status) {
      case NEW -> 4;
      case HOLD -> 3;
      case CONFIRMED -> 2;
      case CANCELED -> 1;
      default -> 4;
    };
  }

}